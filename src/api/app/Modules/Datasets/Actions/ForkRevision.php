<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Datasets\Models\DatasetRevision;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Library\Models\Collection;
use Illuminate\Support\Facades\DB;

class ForkRevision
{
    public function execute(string $owner, string $id): DatasetDraft
    {
        $revision = DatasetRevision::published()->whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->findOrFail($id);
        $snapshot = $revision->frozen_settings;
        abort_unless(isset($snapshot['items']), 422);

        return DB::transaction(function () use ($revision, $snapshot) {
            $suffix = ' · v'.$revision->revision_number;
            $draft = DatasetDraft::create([
                'collection_id' => $revision->collection_id,
                'name' => mb_substr($snapshot['name'], 0, 255 - mb_strlen($suffix)).$suffix,
                'profile_id' => $snapshot['profile_id'],
                'profile_revision' => $snapshot['profile_revision'],
                'goal' => $snapshot['goal'],
                'trigger' => $snapshot['trigger'],
                'settings_snapshot' => $snapshot['settings'],
                'base_revision_id' => $revision->id,
            ]);
            foreach ($snapshot['items'] as $row) {
                $item = new DraftItem([
                    'draft_id' => $draft->id,
                    'collection_id' => $draft->collection_id,
                    'asset_id' => $row['asset_id'],
                    'included' => true,
                    'pinned' => $row['pinned'],
                    'artifact_id' => $row['artifact_id'],
                    'transform_spec' => $row['transform'],
                ]);
                $item->protection_revision_id = $row['protection_revision_id'] ?? null;
                $item->qa_state = $row['qa_state'] ?? 'not_run';
                $item->active_caption_id = $row['caption_revision_id'];
                $item->caption_locked = true;
                $item->caption_review_state = 'confirmed';
                $item->caption_image_sha256 = $row['sha256'];
                $item->save();
            }

            return $draft->refresh();
        });
    }
}
