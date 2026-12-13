<?php

namespace App\Modules\Library\Actions;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Realtime\Actions\RecordEvent;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;

class TrashImage
{
    public function execute(string $owner, string $id, int $version, bool $restore): array
    {
        return DB::transaction(function () use ($owner, $id, $version, $restore) {
            $owned = Collection::where('owner_id', $owner)->select('id');
            $candidate = ImageAsset::withTrashed()->whereIn('collection_id', $owned)->findOrFail($id);
            Collection::lockForUpdate()->findOrFail($candidate->collection_id);
            $asset = ImageAsset::withTrashed()->lockForUpdate()->findOrFail($id);
            abort_if(DB::table('pending_image_deletions')->where('asset_id', $id)->exists(), 404);
            VersionConflict::check($asset->version, $version);
            abort_unless($asset->trashed() === $restore, 409);
            if ($restore) {
                abort_if(ImageAsset::where('collection_id', $asset->collection_id)->where('source_file_id', $asset->source_file_id)->exists(), 409);
            }
            $references = DB::table('dataset_revision_items')->where('asset_id', $id)->pluck('revision_id');
            $exports = DB::table('exports')->whereIn('revision_id', $references)->count();
            $asset->deleted_at = $restore ? null : now();
            $asset->version++;
            $asset->save();
            app(RecordEvent::class)->execute('asset.updated', 'asset', $id, $asset->version, $asset->collection_id, ['trashed' => ! $restore]);

            return ['id' => $id, 'version' => $asset->version, 'trashed' => ! $restore, 'draft_count' => DB::table('draft_items')->where('asset_id', $id)->distinct()->count('draft_id'), 'revision_count' => $references->count(), 'export_count' => $exports];
        });
    }
}
