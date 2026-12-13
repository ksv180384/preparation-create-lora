<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Datasets\Models\DatasetRevision;
use App\Modules\Datasets\Models\DatasetRevisionItem;
use App\Modules\Library\Models\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublishDraft
{
    public function execute(string $owner, string $draftId, array $data): DatasetRevision
    {
        return DB::transaction(function () use ($owner, $draftId, $data) {
            $result = app(PreflightDraft::class)->execute($owner, $draftId, $data['expected_version'], $data['unsaved_edits']);
            abort_unless(hash_equals($result['hash'], $data['hash']), 409);
            if (! $result['ready']) {
                throw ValidationException::withMessages(['preflight' => array_column($result['errors'], 'message_ru')]);
            }
            if (! empty(array_diff($result['warnings'], $data['confirmed_warnings']))) {
                throw ValidationException::withMessages(['warnings' => 'Подтвердите предупреждения проверки.']);
            }
            $snapshot = $result['snapshot'];
            Collection::lockForUpdate()->findOrFail($snapshot['collection_id']);
            $existing = DatasetRevision::published()->where('draft_id', $draftId)->where('manifest_hash', $result['hash'])->first();
            if ($existing) {
                return $existing;
            }
            $draft = DatasetDraft::findOrFail($draftId);
            $base = DatasetRevision::published()->where('draft_id', $draftId)->latest('revision_number')->first() ?? DatasetRevision::find($draft->base_revision_id);
            $previous = collect($base?->frozen_settings['items'] ?? [])->keyBy('asset_id');
            $current = collect($snapshot['items'])->keyBy('asset_id');
            $diff = [
                'added' => $current->keys()->diff($previous->keys())->values()->all(),
                'removed' => $previous->keys()->diff($current->keys())->values()->all(),
                'changed' => $current->filter(fn ($row, $id) => $previous->has($id) && ($row['caption_sha256'] !== $previous[$id]['caption_sha256'] || $row['sha256'] !== $previous[$id]['sha256']))->keys()->values()->all(),
            ];
            $frozen = [
                ...$snapshot,
                'tools' => ['php' => PHP_VERSION, 'pipeline' => 'universal-v1'],
                'diff' => $diff,
                'base_revision_id' => $base?->id,
                'confirmed_warnings' => $result['warnings'],
            ];
            $number = (int) DatasetRevision::where('collection_id', $snapshot['collection_id'])->max('revision_number') + 1;
            $revision = DatasetRevision::create([
                'collection_id' => $snapshot['collection_id'],
                'draft_id' => $draftId,
                'draft_version' => $snapshot['draft_version'],
                'revision_number' => $number,
                'frozen_settings' => $frozen,
                'manifest_hash' => $result['hash'],
            ]);
            foreach ($snapshot['items'] as $row) {
                $artifact = DB::table('studio_artifacts')->where('id', $row['artifact_id'])->firstOrFail();
                DB::table('artifacts')->insertOrIgnore([
                    'id' => $artifact->id,
                    'storage_key' => $artifact->storage_key,
                    'sha256' => $artifact->sha256,
                    'byte_size' => $artifact->bytes,
                    'width' => $row['width'],
                    'height' => $row['height'],
                    'input_fingerprint' => DB::table('complete_receipts')->where('id', $artifact->receipt_id)->value('input_fingerprint'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $item = new DatasetRevisionItem([
                    'revision_id' => $revision->id,
                    'collection_id' => $revision->collection_id,
                    'asset_id' => $row['asset_id'],
                    'source_file_id' => $row['source_file_id'],
                    'artifact_id' => $row['artifact_id'],
                    'export_basename' => $row['export_basename'],
                    'hashes' => [
                        'image' => $row['sha256'],
                        'caption' => $row['caption_sha256'],
                        'source' => $row['original_sha256'],
                    ],
                ]);
                $item->caption_revision_id = $row['caption_revision_id'];
                $item->save();
            }
            $revision->update(['published_at' => now()]);

            return $revision;
        }, 3);
    }
}
