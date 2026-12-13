<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Actions\PruneUnusedMask;
use App\Modules\Library\Models\ImageAsset;
use App\Support\Storage\StudioStorage;
use App\Support\UserFacingHttpException;
use Illuminate\Support\Facades\DB;

class DeleteSceneVariant
{
    public function execute(string $owner, string $assetId, string $id): void
    {
        DB::transaction(function () use ($owner, $assetId, $id) {
            app(WorkQueue::class)->lock();
            $asset = ImageAsset::whereHas('collection', fn ($query) => $query->where('owner_id', $owner))->findOrFail($assetId);
            $run = GenerationRun::where('collection_id', $asset->collection_id)->where('scene_asset_id', $assetId)->lockForUpdate()->findOrFail($id);
            if ($run->state === 'discarded' && ($run->parameters['variant_deleted'] ?? false)) {
                return;
            }
            throw_unless($run->state === 'candidate_ready' && $run->artifact_id, UserFacingHttpException::class, 409, 'Удалить можно только готовый вариант.');
            DB::table('studio_artifacts')->where('id', $run->artifact_id)->update(['discarded_at' => now()]);
            app(GenerateBackground::class)->change($run, 'discarded', ['parameters' => [...$run->parameters, 'variant_deleted' => true]]);
        }, 3);

        rescue(fn () => $this->finish($id));
    }

    /** Keep the artifact ID as a durable cleanup request until its files are released. */
    public function finish(string $id): void
    {
        DB::transaction(function () use ($id) {
            app(WorkQueue::class)->lock();
            $run = GenerationRun::whereNotNull('scene_asset_id')->where('state', 'discarded')->whereNotNull('artifact_id')->lockForUpdate()->find($id);
            if (! $run || ! ($run->parameters['variant_deleted'] ?? false)) {
                return;
            }
            $image = DB::table('studio_artifacts')->where('id', $run->artifact_id)->whereNotNull('discarded_at')->firstOrFail();
            $tasks = DB::table('job_items')->where('inputs->run_id', $id)->whereIn('stage', ['comfy_generate', 'comfy_recover']);
            $attempts = DB::table('job_attempts')->whereIn('item_id', $tasks->select('id'))->pluck('id');
            if (DB::table('resource_leases')->whereIn('attempt_id', $attempts)->exists()) {
                return;
            }
            DB::afterCommit(fn () => rescue(fn () => app(CleanComfySceneFiles::class)->execute($run)));
            $storage = app(StudioStorage::class);
            foreach ($attempts as $attempt) {
                $storage->removeFile('attempts', $attempt.'/comfy.png');
                $storage->removeFile('attempts', $attempt.'/result.png');
            }
            // Saved collection copies live in originals. A direct artifact consumer still needs this physical path.
            if (DB::table('draft_items')->where('artifact_id', $image->id)->exists()
                || DB::table('dataset_revision_items')->where('artifact_id', $image->id)->exists()
                || DB::table('job_items')->whereNotIn('status', ['succeeded', 'failed', 'skipped', 'cancelled'])
                    ->where(fn ($query) => $query->where('inputs->artifact_id', $image->id)->orWhere('inputs->storage_key', $image->storage_key)->orWhere('inputs->source_key', $image->storage_key))->exists()) {
                return;
            }
            $storage->removeFile('artifacts', $image->storage_key);
            $run->update(['artifact_id' => null]);
            $inputs = JobItem::where('job_id', $run->job_id)->firstOrFail()->inputs;
            app(PruneUnusedMask::class)->afterRevisionChange($inputs['plan']['protection_revision_id']);
        }, 3);
    }
}
