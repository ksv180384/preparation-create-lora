<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class CaptionFrame
{
    public function reviewPublished(DraftItem $item, string $sha256): void
    {
        $item->reviewCaptionForImage($sha256);
        $plan = $item->transform_spec['plan'] ?? [];
        if ($item->caption_review_state === 'stale' && $item->qa_state === 'geometry_verified' && ($plan['kind'] ?? null) === 'crop_scale') {
            $caption = CaptionRevision::find($item->active_caption_id);
            $meta = $caption->model_metadata ?? [];
            $frame = $meta['frame_crop'] ?? null;
            if ($frame && $frame['rect'] === $plan['crop_px'] && $frame['target'] === $plan['canvas']
                && ($frame['source'] ?? null) === $plan['source'] && isset($meta['image_sha256'])
                && $meta['image_sha256'] === $this->normalized($item->asset_id)?->sha256) {
                $item->caption_image_sha256 = $sha256;
                $item->caption_review_state = 'confirmed';
            }
        }
        $gallery = DB::table('image_assets as asset')
            ->join('caption_revisions as caption', 'caption.id', '=', 'asset.base_caption_revision_id')
            ->where('asset.id', $item->asset_id)
            ->where(function ($query) use ($sha256) {
                $query->where('caption.model_metadata->image_sha256', $sha256)
                    ->orWhereExists(fn ($known) => $known->selectRaw('1')->from('draft_items as known')
                        ->whereColumn('known.active_caption_id', 'caption.id')
                        ->whereColumn('known.asset_id', 'asset.id')
                        ->where('known.caption_image_sha256', $sha256));
            })
            ->whereRaw("caption.text ~ '[^[:space:]]'")
            ->first(['caption.id', 'asset.base_caption_locked']);
        if (! $gallery || $item->draft()->whereNotNull('base_revision_id')->exists()) {
            return;
        }
        if ($item->active_caption_id && CaptionRevision::whereKey($item->active_caption_id)->whereNotNull('draft_item_id')->exists()) {
            return;
        }

        $item->active_caption_id = $gallery->id;
        $item->caption_locked = $gallery->base_caption_locked;
        $item->caption_image_sha256 = $sha256;
        $item->caption_review_state = 'confirmed';
    }

    public function current(DraftItem $item): ?stdClass
    {
        $id = $item->artifact_id;
        if (! $id && isset($item->transform_spec['generation_run_id']) && ($item->transform_spec['plan']['protection_revision_id'] ?? null) === $item->protection_revision_id) {
            $id = DB::table('generation_runs')->where('id', $item->transform_spec['generation_run_id'])
                ->where('draft_item_id', $item->id)->where('state', 'candidate_ready')->value('artifact_id');
        }
        if (! $id && ! $item->transform_spec) {
            return $this->normalized($item->asset_id);
        }

        return $id ? DB::table('studio_artifacts')->where('collection_id', $item->collection_id)->find($id, ['id', 'storage_key', 'sha256']) : null;
    }

    public function normalized(string $assetId): ?stdClass
    {
        return DB::table('asset_outputs as output')->join('studio_artifacts as image', 'image.id', '=', 'output.artifact_id')
            ->where('output.asset_id', $assetId)->where('output.stage', 'normalize')->first(['image.id', 'image.storage_key', 'image.sha256']);
    }

    public function selected(ImageAsset $asset, string $itemId): stdClass
    {
        $item = DraftItem::where('asset_id', $asset->id)->where('collection_id', $asset->collection_id)->lockForUpdate()->findOrFail($itemId);

        return $this->current($item) ?? throw ValidationException::withMessages(['frame' => 'Изображение кадра изменилось. Откройте актуальный результат.']);
    }

    public function verify(ImageAsset $asset, array $selection): stdClass
    {
        $artifact = $this->selected($asset, $selection['frame_item_id']);
        if ($artifact->id !== $selection['frame_artifact_id']) {
            throw ValidationException::withMessages(['frame' => 'Изображение кадра изменилось. Откройте актуальный результат.']);
        }

        return $artifact;
    }
}
