<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\ProtectionRevision;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DraftFrameOptions
{
    /** @param Collection<int,ImageAsset> $assets */
    public function workspaceFrames(Collection $assets): Collection
    {
        $framed = $assets->filter(fn ($asset) => $asset->frame_crop !== null || $asset->active_protection_id);
        $masks = ProtectionRevision::whereIn('id', $framed->pluck('active_protection_id')->filter())->get()->keyBy('id');
        $normalized = DB::table('asset_outputs')->whereIn('asset_id', $framed->pluck('id'))->where('stage', 'normalize')->pluck('artifact_id', 'asset_id');
        $options = app(WorkspaceCropOption::class);

        return $framed->mapWithKeys(function ($asset) use ($masks, $normalized, $options) {
            $mask = $masks->get($asset->active_protection_id);
            $image = $normalized->get($asset->id);
            $crop = $options->forAsset($asset, $mask, $image);
            $review = $mask && $image && ($crop['reason'] ?? null) !== 'MASK_SIZE_CHANGED' && $mask->reviewStateFor($asset) === 'needs_review'
                ? ['revision' => $mask->id, 'normalized' => $image, 'source' => [$mask->normalized_width, $mask->normalized_height]]
                : null;

            return [$asset->id => ['crop' => $crop, 'review' => $review]];
        });
    }

    /** @return Builder<DraftItem> */
    public function singleItems(string $collection): Builder
    {
        return DraftItem::where('collection_id', $collection)->with('draft:id,profile_id')
            ->whereIn('draft_id', DB::table('draft_items')->where('collection_id', $collection)
                ->groupBy('draft_id')->havingRaw('count(*) = 1')->select('draft_id'))
            ->whereNotNull('artifact_id')->whereNotNull('active_caption_id')->where('caption_review_state', 'confirmed');
    }

    /** @param Collection<int,DraftItem> $items */
    public function savedVariants(Collection $items, Collection $variants): Collection
    {
        $captions = CaptionRevision::whereIn('id', $items->pluck('active_caption_id')->unique())->get()->keyBy('id');
        $result = [];
        foreach ($items as $item) {
            $variant = $variants->get($item->artifact_id);
            $caption = $captions->get($item->active_caption_id);
            if (! $variant || $variant['status'] !== 'ready' || $variant['asset_id'] !== $item->asset_id
                || $variant['sha256'] !== $item->caption_image_sha256 || ! $caption
                || $caption->asset_id !== $item->asset_id || trim($caption->text) === '') {
                continue;
            }
            $result[$item->id] = [...$variant, 'source_item_id' => $item->id, 'profile_id' => $item->draft->profile_id,
                'caption' => $caption->text, 'caption_revision_id' => $caption->id, 'caption_revision' => $caption,
                'caption_locked' => $item->caption_locked];
        }

        return collect($result);
    }

    /** @param Collection<int,ImageAsset> $assets */
    public function variants(string $collection, Collection $assets, ?Collection $workspaceCrops = null): Collection
    {
        $ids = $assets->pluck('id')->all();
        $assets = $assets->keyBy('id');
        $rows = app(ListPreparedFrames::class)->published($collection, $ids)
            ->leftJoin('artifacts as dimensions', 'dimensions.id', '=', 'image.id')
            ->leftJoin('result_qas as qa', 'qa.artifact_id', '=', 'image.id')
            ->leftJoin('generation_runs as run', 'run.id', '=', 'qa.run_id')
            ->whereNull('image.discarded_at')->orderByDesc('image.created_at')->orderByDesc('image.id')
            ->get(['image.id', 'image.sha256', 'image.created_at', 'task.inputs', 'task.stage', 'draft.name',
                'dimensions.width', 'dimensions.height', 'run.state', 'qa.integrity_passed', 'qa.signals']);
        $captions = $this->captions($ids, $rows->pluck('sha256', 'id'));
        $variants = [];
        foreach ($rows as $row) {
            $inputs = json_decode($row->inputs, true, flags: JSON_THROW_ON_ERROR);
            $asset = $assets[$inputs['asset_id']];
            $generated = $row->stage !== 'transform';
            $spec = $inputs['transform'] ?? ['plan' => $inputs['plan'], 'confirmed' => true, 'generation_run_id' => $inputs['run_id']];
            $plan = $spec['plan'] ?? [];
            $protection = $plan['protection_revision_id'] ?? $spec['protection_revision_id'] ?? null;
            $currentMask = $protection === $asset->active_protection_id;
            $status = match (true) {
                ! $generated => $currentMask ? 'ready' : 'stale',
                $row->state === 'rejected' => 'rejected',
                ! $row->integrity_passed => 'invalid',
                $row->state === 'accepted' => $currentMask ? 'ready' : 'stale',
                $row->state === 'candidate_ready' && $currentMask => 'candidate',
                default => 'invalid',
            };
            $byImage = $captions[$asset->id] ?? [];
            $caption = $byImage[$row->sha256] ?? null;
            $frame = $asset->frame_crop;
            $sameCanvas = $frame && $currentMask && ($plan['canvas'] ?? null) === $frame['target'] && ($plan['source'] ?? null) === $frame['source'];
            $rect = $plan['frame_rect'] ?? ($generated ? null : ($plan['crop_px'] ?? null));
            $suggestion = $workspaceCrops?->get($asset->id);
            $variants[$row->id] = ['asset_id' => $asset->id, 'artifact' => $row->id, 'kind' => $generated ? 'canvas' : 'crop',
                'matches_workspace' => $sameCanvas && $rect === $frame['rect'],
                'matches_adjusted_crop' => $sameCanvas && ($suggestion['adjusted'] ?? false) && $rect === $suggestion['frame']['rect'],
                'target' => $row->width ? [$row->width, $row->height] : ($plan['canvas'] ?? []), 'name' => $row->name,
                'created_at' => Carbon::parse($row->created_at)->toIso8601String(), 'caption' => $caption->text ?? '',
                'status' => $status, 'signals' => json_decode($row->signals ?? '[]', true, flags: JSON_THROW_ON_ERROR),
                'spec' => $spec, 'sha256' => $row->sha256, 'protection' => $protection, 'caption_revision' => $caption];
        }

        return collect($variants);
    }

    private function captions(array $assets, Collection $artifactHashes): array
    {
        $known = DB::table('draft_items')->whereIn('asset_id', $assets)->whereNotNull('active_caption_id')
            ->whereNotNull('caption_image_sha256')->get(['active_caption_id as id', 'caption_image_sha256 as hash']);
        $published = DB::table('dataset_revision_items')->whereIn('asset_id', $assets)->whereNotNull('caption_revision_id')
            ->select('caption_revision_id as id')->selectRaw("hashes->>'image' as hash")->get();
        $known = $known->concat($published)->groupBy('id');
        $revisions = CaptionRevision::whereIn('asset_id', $assets)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('caption_proposals as p')->whereColumn('p.caption_revision_id', 'caption_revisions.id')
                ->where(fn ($q) => $q->whereNull('p.resolution')->orWhere('p.resolution', '!=', 'apply')))
            ->orderByDesc('created_at')->orderByDesc('id')->get();
        $matches = [];
        foreach ($revisions as $revision) {
            $metadata = $revision->model_metadata ?? [];
            $keys = [$metadata['image_sha256'] ?? null, $metadata['frame_artifact_id'] ?? null, $metadata['artifact_id'] ?? null];
            foreach ($known->get($revision->id, []) as $link) {
                $keys[] = $link->hash;
            }
            foreach (array_filter($keys) as $key) {
                $hash = $artifactHashes->get($key, $key);
                $matches[$revision->asset_id][$hash] ??= $revision;
            }
        }

        return $matches;
    }
}
