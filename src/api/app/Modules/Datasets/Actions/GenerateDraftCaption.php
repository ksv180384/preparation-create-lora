<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Integrations\Actions\QueueLmRequest;
use App\Modules\Jobs\Models\Job;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GenerateDraftCaption
{
    public function execute(string $owner, string $draft, string $id, array $data): Job
    {
        return DB::transaction(function () use ($owner, $draft, $id, $data) {
            $item = DraftItem::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->where('draft_id', $draft)->lockForUpdate()->findOrFail($id);
            VersionConflict::check($item->version, $data['expected_version']);
            $asset = ImageAsset::findOrFail($item->asset_id);
            $artifactId = $item->artifact_id ?? ($item->transform_spec ? null : DB::table('asset_outputs')->where('asset_id', $asset->id)->where('stage', 'normalize')->value('artifact_id'));
            $artifact = DB::table('studio_artifacts')->where('collection_id', $item->collection_id)->where('id', $artifactId)->first();
            if (! $artifact) {
                throw ValidationException::withMessages(['frame' => 'Дождитесь подготовки итогового кадра.']);
            }

            return app(QueueLmRequest::class)->caption($owner, $item->collection_id, $data, [
                'asset_id' => $asset->id,
                'draft_item_id' => $id,
                'item_version' => $item->version, 'protection_revision_id' => $item->protection_revision_id,
                'artifact_id' => $artifact->id,
                'storage_key' => $artifact->storage_key,
                'image_sha256' => $artifact->sha256,
                'transform' => $item->transform_spec,
                'replace_locked' => (bool) ($data['replace_locked'] ?? false),
            ]);
        });
    }
}
