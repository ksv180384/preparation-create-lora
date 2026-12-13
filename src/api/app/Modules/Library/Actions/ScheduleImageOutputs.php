<?php

namespace App\Modules\Library\Actions;

use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Support\Facades\DB;

class ScheduleImageOutputs
{
    public function execute(ImageAsset $asset): void
    {
        DB::transaction(function () use ($asset) {
            $asset = ImageAsset::lockForUpdate()->findOrFail($asset->id);
            $existing = DB::table('asset_outputs')->where('asset_id', $asset->id)->pluck('stage')->all();
            $source = $asset->sourceFile()->firstOrFail();
            $entries = [];
            foreach (array_diff(['thumbnail', 'normalize'], $existing) as $stage) {
                $entries[] = ['stage' => $stage, 'resource_class' => 'cpu', 'inputs' => ['asset_id' => $asset->id, 'source_sha256' => $source->sha256, 'policy_version' => 1]];
            }
            if ($entries !== []) {
                app(CreateJob::class)->execute($asset->collection_id, $entries);
            }
        });
    }
}
