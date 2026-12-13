<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\ProtectionRevision;
use App\Support\UserFacingHttpException;
use Illuminate\Support\Facades\DB;

class QueueSceneRemoval
{
    public function variants(string $owner, string $id, string $normalized, string $revision): array
    {
        $asset = ImageAsset::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->findOrFail($id);
        $copy = ImageAsset::query()->join('source_files as source', 'source.id', '=', 'image_assets.source_file_id')
            ->where('image_assets.collection_id', $asset->collection_id)
            ->whereColumn('source.sha256', 'image.sha256')
            ->orderBy('image_assets.id')->limit(1)->select('image_assets.id');

        return DB::table('generation_runs as run')
            ->join('job_items as task', 'task.job_id', '=', 'run.job_id')
            ->join('studio_artifacts as image', 'image.id', '=', 'run.artifact_id')
            ->where('run.scene_asset_id', $id)->where('run.state', 'candidate_ready')
            ->where('task.inputs->plan->normalized_id', $normalized)
            ->where('task.inputs->plan->protection_revision_id', $revision)
            ->whereNull('image.discarded_at')
            ->orderBy('run.created_at')->orderBy('run.job_id')
            ->select(['run.id', 'run.artifact_id'])->selectSub($copy, 'saved_asset_id')
            ->get()->all();
    }

    public function execute(string $owner, string $id, string $normalized, string $revision, ?string $redrawFrom = null, bool $onOpen = false): ?GenerationRun
    {
        return DB::transaction(function () use ($owner, $id, $normalized, $revision, $redrawFrom, $onOpen) {
            app(WorkQueue::class)->lock();
            $asset = ImageAsset::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->lockForUpdate()->findOrFail($id);
            throw_unless($asset->active_protection_id === $revision && DB::table('asset_outputs')->where(['asset_id' => $id, 'stage' => 'normalize', 'artifact_id' => $normalized])->exists(), UserFacingHttpException::class, 409, 'Изображение или маска изменились. Откройте кадр заново.');
            $mask = ProtectionRevision::where('asset_id', $id)->findOrFail($revision);
            $plan = $this->plan($mask, $normalized);
            $runs = GenerationRun::where('scene_asset_id', $id)->where('plan_key', $plan['key']);
            if ($redrawFrom !== null) {
                throw_unless((clone $runs)->whereKey($redrawFrom)->where('state', 'candidate_ready')->exists(), UserFacingHttpException::class, 409, 'Откройте готовый вариант для текущей маски.');
            }
            $existing = (clone $runs)->whereNotIn('state', ['failed', 'cancelled', 'discarded'])
                ->latest()->orderByDesc('job_id')->first();
            if ($existing && $existing->id !== $redrawFrom) {
                return $existing;
            }
            if (! $existing && $onOpen && (clone $runs)->where('state', 'discarded')->where('parameters->variant_deleted', true)->exists()) {
                return null;
            }

            do {
                $seed = random_int(0, 2147483647);
            } while ((clone $runs)->where('seed', $seed)->exists());
            $action = app(GenerateBackground::class);
            $run = $action->startRun($owner, $asset, $plan, $seed, null);
            $action->event($run);

            return $run;
        });
    }

    private function plan(ProtectionRevision $mask, string $normalized): array
    {
        $width = $mask->normalized_width;
        $height = $mask->normalized_height;
        [$left, $top, $right, $bottom] = $mask->bounds;
        $pad = max(64, (int) ceil(max(($right - $left) * $width, ($bottom - $top) * $height) / 3));
        $x = max(0, (int) floor($left * $width) - $pad);
        $y = max(0, (int) floor($top * $height) - $pad);
        $w = min($width, (int) ceil($right * $width) + $pad) - $x;
        $h = min($height, (int) ceil($bottom * $height) + $pad) - $y;
        $scale = 1024 / max($w, $h);
        $side = static fn (int $length): int => max(64, 16 * (int) round($length * $scale / 16));

        return [
            'kind' => 'scene_removal',
            'key' => hash('sha256', implode(':', ['scene-removal-v1', ComfyWorkflow::GRAPH_SHA, $normalized, $mask->id])),
            'normalized_id' => $normalized,
            'protection_revision_id' => $mask->id,
            'source' => [$width, $height],
            'crop_px' => [$x, $y, $w, $h],
            'canvas' => [$side($w), $side($h)],
            'instruction' => 'Remove the selected person completely. Reconstruct the empty background in the masked area using the surrounding scene as reference. Continue its perspective, textures, lighting and colours. Fill the missing area with background only, without people, silhouettes, body parts or text.',
        ];
    }
}
