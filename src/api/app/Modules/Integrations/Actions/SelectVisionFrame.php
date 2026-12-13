<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Support\Facades\DB;

class SelectVisionFrame
{
    public function execute(string $owner, string $collection, string $assetId): array
    {
        Collection::where('owner_id', $owner)->findOrFail($collection);
        $asset = ImageAsset::where('collection_id', $collection)->findOrFail($assetId);
        $artifact = DB::table('asset_outputs as o')->join('studio_artifacts as a', 'a.id', '=', 'o.artifact_id')->where('o.asset_id', $asset->id)->where('o.stage', 'normalize')->firstOrFail(['a.id', 'a.storage_key', 'a.sha256']);

        return [
            'asset_id' => $asset->id,
            'artifact_id' => $artifact->id,
            'storage_key' => $artifact->storage_key,
            'image_sha256' => $artifact->sha256,
        ];
    }
}
