<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Library\Models\ImageAsset;
use App\Support\Storage\StudioStorage;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DeletePreparedFrame
{
    public function execute(string $owner, string $assetId, string $artifact): bool
    {
        $file = DB::transaction(function () use ($owner, $assetId, $artifact) {
            app(WorkQueue::class)->lock();
            $asset = ImageAsset::whereHas('collection', fn ($q) => $q->where('owner_id', $owner))->lockForUpdate()->findOrFail($assetId);
            $image = app(ListPreparedFrames::class)->published($asset->collection_id, [$assetId])
                ->where('image.id', $artifact)->firstOrFail(['image.storage_key', 'image.discarded_at', 'task.inputs']);
            if (! $image->discarded_at) {
                DB::table('studio_artifacts')->where('id', $artifact)->update(['discarded_at' => now()]);
            }
            $run = json_decode($image->inputs, true, flags: JSON_THROW_ON_ERROR)['run_id'] ?? null;
            $used = DB::table('draft_items')->where('asset_id', $assetId)->where(function ($q) use ($artifact, $run) {
                $q->where('artifact_id', $artifact);
                if ($run) {
                    $q->orWhere('transform_spec->generation_run_id', $run);
                }
            })->exists() || DB::table('dataset_revision_items')->where('artifact_id', $artifact)->exists()
                || DB::table('job_items')->where(fn ($q) => $q->where('inputs->artifact_id', $artifact)->orWhere('inputs->storage_key', $image->storage_key))
                    ->whereNotIn('status', ['succeeded', 'failed', 'cancelled', 'skipped'])->exists();

            return $used ? null : $image->storage_key;
        }, 3);
        if ($file !== null) {
            $path = app(StudioStorage::class)->path('artifacts', $file);
            if (is_file($path) && ! @unlink($path)) {
                clearstatcache(true, $path);
                if (is_file($path)) {
                    throw new RuntimeException('Не удалось удалить файл варианта.');
                }
            }
        }

        return $file === null;
    }
}
