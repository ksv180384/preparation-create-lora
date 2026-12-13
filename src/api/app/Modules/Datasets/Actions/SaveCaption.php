<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\CaptionProposal;
use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Realtime\Actions\RecordEvent;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaveCaption
{
    public function execute(
        ImageAsset|DraftItem $target,
        int $expectedVersion,
        string $text,
        string $source = 'manual',
        ?string $inputFingerprint = null,
        array $modelMetadata = [],
        bool $replaceLocked = false,
    ): CaptionRevision {
        if (! in_array($source, ['imported', 'manual', 'generated'], true)) {
            throw new InvalidArgumentException('Unknown caption source');
        }

        return DB::transaction(function () use ($target, $expectedVersion, $text, $source, $inputFingerprint, $modelMetadata, $replaceLocked) {
            $current = $target->newQuery()->lockForUpdate()->findOrFail($target->getKey());
            $draftItem = $current instanceof DraftItem;
            $link = $draftItem ? 'active_caption_id' : 'base_caption_revision_id';
            $lock = $draftItem ? 'caption_locked' : 'base_caption_locked';
            $stale = $current->version !== $expectedVersion;
            if ($source !== 'generated') {
                VersionConflict::check($current->version, $expectedVersion);
            }
            $frames = app(CaptionFrame::class);
            $previous = $current->getAttribute($link);
            if ($current instanceof ImageAsset && ! isset($modelMetadata['image_sha256'])) {
                $image = isset($modelMetadata['frame_artifact_id']) ? $frames->verify($current, $modelMetadata) : $frames->normalized($current->id);
                if ($image) {
                    $modelMetadata['image_sha256'] = $image->sha256;
                    $modelMetadata['artifact_id'] = $image->id;
                }
            }
            if ($current instanceof DraftItem && ! isset($modelMetadata['image_sha256'])) {
                $modelMetadata['image_sha256'] = $frames->current($current)?->sha256;
            }
            $revision = CaptionRevision::create([
                'asset_id' => $draftItem ? $current->asset_id : $current->id,
                'draft_item_id' => $draftItem ? $current->id : null,
                'text' => $text,
                'source' => $source,
                'based_on_version' => $expectedVersion,
                'input_fingerprint' => $inputFingerprint,
                'model_metadata' => $modelMetadata,
            ]);
            if ($source === 'generated' && ($stale || ($current->getAttribute($lock) && ! $replaceLocked))) {
                $proposal = CaptionProposal::create(['caption_revision_id' => $revision->id, 'conflict_reason' => $stale ? 'version_changed' : 'locked']);

                app(RecordEvent::class)->execute('caption.proposed', 'caption_proposal', $proposal->id, 1, $current->collection_id, ['asset_id' => $revision->asset_id]);

                return $revision;
            }
            $current->setAttribute($link, $revision->id);
            $current->setAttribute($lock, $source !== 'generated');
            if ($draftItem) {
                $current->caption_image_sha256 = $modelMetadata['image_sha256'] ?? null;
                $current->caption_review_state = 'confirmed';
                if ($source === 'generated' && ($actual = $frames->current($current))) {
                    $current->reviewCaptionForImage($actual->sha256);
                }
            }
            $current->version++;
            $current->save();
            $events = app(RecordEvent::class);
            if ($current instanceof DraftItem) {
                $draft = $current->draft()->firstOrFail();
                $events->execute('draft.updated', 'draft', $draft->id, $draft->version, $draft->collection_id, ['item_id' => $current->id]);
            } else {
                if (trim($text) !== '') {
                    $sourceRevisions = CaptionRevision::where('asset_id', $current->id)->whereNull('draft_item_id');
                    $empty = (clone $sourceRevisions)->whereRaw("text !~ '[^[:space:]]'")->pluck('id');
                    $items = DraftItem::where('asset_id', $current->id)
                        ->whereHas('draft', fn ($query) => $query->whereNull('base_revision_id'))
                        ->where(fn ($query) => $query->whereNull('active_caption_id')->orWhereIn('active_caption_id', $sourceRevisions->select('id')))
                        ->orderBy('id')->lockForUpdate()->get();
                    foreach ($items as $item) {
                        $actual = $frames->current($item);
                        $matches = $actual && $actual->sha256 === ($modelMetadata['image_sha256'] ?? null);
                        $selected = $item->id === ($modelMetadata['frame_item_id'] ?? null);
                        $plain = ! isset($modelMetadata['frame_item_id']) && ! $item->transform_spec && ! $item->artifact_id && $item->active_caption_id === $previous;
                        if ($item->active_caption_id && ! $empty->contains($item->active_caption_id) && ! $matches && ! $selected && ! $plain) {
                            continue;
                        }
                        $item->active_caption_id = $revision->id;
                        $item->caption_locked = $current->base_caption_locked;
                        $item->caption_image_sha256 = $modelMetadata['image_sha256'] ?? $actual?->sha256;
                        $item->caption_review_state = 'confirmed';
                        if ($actual) {
                            $item->reviewCaptionForImage($actual->sha256);
                        }
                        $item->version++;
                        $item->save();
                    }
                }
                $events->execute('asset.updated', 'asset', $current->id, $current->version, $current->collection_id, ['caption_revision_id' => $revision->id]);
            }

            return $revision;
        }, 3);
    }
}
