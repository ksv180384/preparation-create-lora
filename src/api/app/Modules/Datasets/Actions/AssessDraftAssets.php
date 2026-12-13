<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Library\Actions\PersonDecision;
use App\Modules\Library\Models\ImageAsset;
use App\Support\Storage\StudioStorage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AssessDraftAssets
{
    /** @param Collection<int,ImageAsset> $assets */
    public function execute(Collection $assets, bool $verifyHashes): array
    {
        $failed = DB::table('asset_outputs as o')->join('job_items as j', 'j.id', '=', 'o.item_id')
            ->whereIn('o.asset_id', $assets->pluck('id'))->where('o.stage', 'normalize')
            ->where('j.status', 'failed')->pluck('o.asset_id')->flip();
        $people = app(PersonDecision::class)->forAssets($assets->pluck('id')->all());
        $result = [];
        foreach ($assets as $asset) {
            $reason = $asset->technical_block_code ?? PersonDecision::block($people[$asset->id]['decision']);
            $source = $asset->sourceFile;
            if ($asset->trashed()) {
                $reason = 'TRASHED';
            } elseif (! $source || ! str_starts_with($source->storage_key, 'originals/')) {
                $reason = 'MISSING_FILE';
            } elseif (! $reason) {
                $path = app(StudioStorage::class)->path('originals', substr($source->storage_key, strlen('originals/')));
                if (! is_file($path)) {
                    $reason = 'MISSING_FILE';
                } elseif (filesize($path) !== $source->byte_size || ($verifyHashes && hash_file('sha256', $path) !== $source->sha256)) {
                    $reason = 'DAMAGED_FILE';
                } elseif ($failed->has($asset->id)) {
                    $reason = 'NORMALIZATION_FAILED';
                }
            }
            $result[$asset->id] = $reason;
        }

        return $result;
    }
}
