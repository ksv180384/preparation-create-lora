<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Support\FailureMessage;
use App\Support\Storage\StudioStorage;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;

class PreflightDraft
{
    public function execute(string $owner, string $draftId, int $version, bool $unsaved = false): array
    {
        return DB::transaction(function () use ($owner, $draftId, $version, $unsaved) {
            $draft = DatasetDraft::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->lockForUpdate()->findOrFail($draftId);
            VersionConflict::check($draft->version, $version);
            $items = $draft->items()->where('included', true)->orderBy('id')->get();
            $assets = ImageAsset::withTrashed()->with('sourceFile')->whereIn('id', $items->pluck('asset_id'))->orderBy('id')->lockForUpdate()->get();
            $blocks = app(AssessDraftAssets::class)->execute($assets, true);
            $byId = $assets->keyBy('id');
            $normalized = DB::table('asset_outputs')->whereIn('asset_id', $items->pluck('asset_id'))->where('stage', 'normalize')->pluck('artifact_id', 'asset_id');
            $media = DB::table('studio_artifacts')->whereIn('id', $items->pluck('artifact_id')->merge($normalized->values())->filter())->get()->keyBy('id');
            $captions = CaptionRevision::whereIn('id', $items->pluck('active_caption_id'))->get()->keyBy('id');
            $errors = [];
            $rows = [];
            $bytes = 0;
            if ($unsaved) {
                $errors[] = ['code' => 'UNSAVED_EDITS'];
            }
            if ($items->isEmpty()) {
                $errors[] = ['code' => 'EMPTY_DATASET'];
            }
            foreach ($items as $index => $item) {
                $asset = $byId->get($item->asset_id);
                $artifact = $media->get($item->artifact_id ?? ($item->transform_spec ? null : $normalized->get($asset->id)));
                $caption = $captions->get($item->active_caption_id);
                $problems = [
                    $blocks[$asset->id],
                    ($item->qa_state === 'stale' || $item->protection_revision_id !== $asset->active_protection_id) ? 'PROTECTION_QA_REQUIRED' : null,
                    trim($caption->text ?? '') === '' ? 'EMPTY_CAPTION' : null,
                ];
                if (($item->transform_spec['plan']['kind'] ?? '') === 'canvas') {
                    $proof = $item->transform_spec['outpaint'] ?? [];
                    if ($item->qa_state !== 'outpaint_accepted' || ! $artifact || ($proof['artifact_id'] ?? null) !== $artifact->id || ($proof['mask_revision_id'] ?? null) !== $asset->active_protection_id || ($proof['sha256'] ?? null) !== $artifact->sha256 || ! DB::table('generation_reviews as r')->join('result_qas as q', 'q.id', '=', 'r.qa_id')->where('r.id', $proof['review_id'] ?? null)->where('q.id', $proof['qa_id'] ?? null)->where('q.run_id', $item->transform_spec['generation_run_id'] ?? null)->where('q.artifact_id', $artifact->id)->where('q.integrity_passed', true)->where('r.decision', 'accept')->exists()) {
                        $problems[] = 'OUTPAINT_REVIEW_REQUIRED';
                    }
                }
                if ($item->caption_review_state === 'stale' || $item->caption_review_state === 'needs_review') {
                    $problems[] = 'CAPTION_REVIEW_REQUIRED';
                }
                $path = $artifact ? app(StudioStorage::class)->path('artifacts', $artifact->storage_key) : null;
                $size = $path && is_file($path) ? @getimagesize($path) : false;
                if (! $size || $size[2] !== IMAGETYPE_PNG || $size[0] * $size[1] > 50000000 || filesize($path) !== (int) $artifact->bytes || hash_file('sha256', $path) !== $artifact->sha256) {
                    $problems[] = 'INVALID_ARTIFACT';
                }
                if ($draft->profile_id === TrainerProfile::KLEIN) {
                    if ($size && $size[2] === IMAGETYPE_PNG && $size[0] * $size[1] <= 50000000 && $this->hasTransparentPixels($path)) {
                        $problems[] = 'TRAINER_OPAQUE_PNG_REQUIRED';
                    }
                    $preview = app(PreviewTrainerGeometry::class)->forItem($item);
                    if (! $preview || ! $preview['identity'] || ! $preview['protection_safe']) {
                        $problems[] = 'TRAINER_GEOMETRY_REQUIRED';
                    }
                }
                foreach (array_filter($problems) as $code) {
                    $errors[] = ['item_id' => $item->id, 'code' => $code];
                }
                $text = $this->exportCaption($caption->text ?? '', $draft->trigger);
                $bytes += (int) ($artifact->bytes ?? 0) + strlen($text) + 2048;
                $rows[] = [
                    'asset_id' => $asset->id,
                    'asset_version' => $asset->version, 'protection_revision_id' => $item->protection_revision_id, 'qa_state' => $item->qa_state,
                    'item_version' => $item->version,
                    'source_file_id' => $asset->source_file_id,
                    'original_name' => $asset->original_name,
                    'original_sha256' => $asset->sourceFile?->sha256,
                    'artifact_id' => $artifact?->id,
                    'sha256' => $artifact?->sha256,
                    'width' => $size ? $size[0] : null,
                    'height' => $size ? $size[1] : null,
                    'bytes' => (int) ($artifact->bytes ?? 0),
                    'export_basename' => sprintf('%05d-%s', $index + 1, substr($asset->id, -12)),
                    'transform' => $item->transform_spec,
                    'caption_revision_id' => $caption?->id,
                    'caption_sha256' => hash('sha256', $text),
                    'caption' => $text,
                    'pinned' => (bool) $item->pinned,
                ];
            }
            $root = config('studio.storage_root').'/exports';
            $free = is_dir($root) ? disk_free_space($root) : false;
            if ($free === false || $free < 2 * $bytes + (int) config('studio.export_reserve_bytes', 1048576)) {
                $errors[] = ['code' => 'DISK_FULL'];
            }
            $snapshot = [
                'collection_id' => $draft->collection_id,
                'draft_id' => $draftId,
                'draft_version' => $draft->version,
                'name' => $draft->name,
                'profile_id' => $draft->profile_id ?? TransformDraftItem::PROFILE,
                'profile_revision' => $draft->profile_revision ?? '1',
                'goal' => $draft->goal,
                'trigger' => $draft->trigger,
                'settings' => $draft->settings_snapshot,
                'items' => $rows,
            ];

            return [
                'snapshot' => $snapshot,
                'hash' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
                'errors' => array_map(fn ($error) => [...$error, 'message_ru' => FailureMessage::forCode($error['code'])], $errors),
                'warnings' => ['UNVERIFIED_TRAINER'],
                'ready' => $errors === [],
            ];
        }, 3);
    }

    private function exportCaption(string $text, ?string $trigger): string
    {
        if ($trigger === null || $trigger === '' || trim($text) === '') {
            return $text;
        }

        $word = preg_quote($trigger, '/');
        $pattern = '/(?<![\pL\pM\pN_-])'.$word.'(?![\pL\pM\pN_-])/iu';
        $formatted = preg_replace_callback($pattern, fn () => $trigger, $text, -1, $matches);

        return $matches && $formatted !== null ? $formatted : $trigger.', '.$text;
    }

    private function hasTransparentPixels(string $path): bool
    {
        $image = imagecreatefrompng($path);
        if (! $image) {
            return true;
        }
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        $transparent = imagecolortransparent($image);
        $width = imagesx($image);
        $height = imagesy($image);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $color = imagecolorat($image, $x, $y);
                if (($color >> 24) > 0 || $color === $transparent) {
                    return true;
                }
            }
        }

        return false;
    }
}
