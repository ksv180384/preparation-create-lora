<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Library\Models\ImageAsset;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ListPreparedFrames
{
    public function forAsset(ImageAsset $asset): array
    {
        $rows = $this->published($asset->collection_id, [$asset->id])->whereNull('image.discarded_at')
            ->select(['image.id', 'image.created_at', 'draft.name'])
            ->selectRaw("coalesce(task.inputs->'plan', task.inputs->'transform'->'plan') as plan")
            ->orderByDesc('image.created_at')->orderByDesc('image.id')->get();

        $frames = [];
        foreach ($rows as $row) {
            $plan = json_decode($row->plan ?? 'null', true, flags: JSON_THROW_ON_ERROR);
            if (! isset($plan['canvas'], $plan['source'], $plan['crop_px'])) {
                continue;
            }
            $rect = $plan['frame_rect'] ?? ($plan['kind'] === 'canvas' ? $this->legacyCanvas($plan) : $plan['crop_px']);
            if ($rect !== null && max($plan['canvas']) <= 8192) {
                $frames[] = ['artifact' => $row->id, 'name' => $row->name, 'created_at' => Carbon::parse($row->created_at)->toIso8601String(),
                    'kind' => $plan['kind'], 'source' => $plan['source'], 'rect' => $rect, 'target' => $plan['canvas']];
            }
        }

        return $frames;
    }

    public function published(string $collection, array $assets): Builder
    {
        return DB::table('job_items as task')
            ->join('job_attempts as attempt', 'attempt.item_id', '=', 'task.id')
            ->join('complete_receipts as receipt', 'receipt.attempt_id', '=', 'attempt.id')
            ->join('studio_artifacts as image', 'image.receipt_id', '=', 'receipt.id')
            ->leftJoin('draft_items as item', 'item.id', '=', DB::raw("(task.inputs->>'draft_item_id')::uuid"))
            ->leftJoin('dataset_drafts as draft', 'draft.id', '=', 'item.draft_id')
            ->where('image.collection_id', $collection)->whereIn('task.inputs->asset_id', $assets)
            ->whereRaw("task.inputs->'plan'->>'kind' IS DISTINCT FROM 'scene_removal'")
            ->whereIn('task.stage', ['transform', 'comfy_generate', 'comfy_recover']);
    }

    /** Older automatic canvas plans store placement in output pixels. Only offer a lossless reconstruction. */
    private function legacyCanvas(array $plan): ?array
    {
        $scale = $plan['scale'] ?? 0;
        if ($scale <= 0 || ! isset($plan['offset'], $plan['retained'])) {
            return null;
        }
        [$tw, $th] = $plan['canvas'];
        [$cx, $cy, $cw, $ch] = $plan['crop_px'];
        [$sw, $sh] = $plan['source'];
        [$ox, $oy] = $plan['offset'];
        $width = (int) round($tw / $scale);
        $height = (int) round($th / $scale);
        $x = $cx - (int) round($ox / $scale);
        $y = $cy - (int) round($oy / $scale);
        if ($width < $tw || $height < $th || $width * $th !== $height * $tw
            || [max(0, $x), max(0, $y), min($sw, $x + $width), min($sh, $y + $height)] !== [$cx, $cy, $cx + $cw, $cy + $ch]) {
            return null;
        }
        $ratio = $tw / $width;
        $retained = [(int) round($cw * $ratio), (int) round($ch * $ratio)];
        $offset = [min($tw - $retained[0], (int) round(($cx - $x) * $ratio)), min($th - $retained[1], (int) round(($cy - $y) * $ratio))];

        return $retained === $plan['retained'] && $offset === $plan['offset'] ? [$x, $y, $width, $height] : null;
    }
}
