<?php

namespace App\Modules\Library\Actions;

use App\Modules\Jobs\Actions\WorkQueue;
use App\Support\Storage\StudioStorage;
use Illuminate\Support\Facades\DB;

class PruneUnusedMask
{
    public function afterRevisionChange(string $revision): void
    {
        DB::afterCommit(function () use ($revision) {
            $id = DB::table('protection_revisions')->where('id', $revision)->value('mask_artifact_id');
            if ($id) {
                rescue(fn () => $this->execute($id));
            }
        });
    }

    /** Keep immutable revision metadata. StoreBinaryMask restores the PNG under the same content lock on a later identical save. */
    public function execute(string $id): void
    {
        DB::transaction(function () use ($id) {
            app(WorkQueue::class)->lock();
            $mask = DB::table('mask_artifacts')->where('id', $id)->first();
            if (! $mask) {
                return;
            }
            $storage = app(StudioStorage::class);
            $storage->lockContent($mask->sha256);
            if (! is_file($storage->path('artifacts', $mask->storage_key))) {
                return;
            }
            $revisions = DB::table('protection_revisions')->where('mask_artifact_id', $id)->pluck('id');
            if (DB::table('image_assets')->whereIn('active_protection_id', $revisions)->exists()
                || DB::table('protection_revisions')->whereIn('parent_revision_id', $revisions)->exists()
                || DB::table('result_qas')->whereIn('protection_revision_id', $revisions)->exists()
                || DB::table('draft_items')->whereIn('protection_revision_id', $revisions)
                    ->orWhereIn('transform_spec->protection_revision_id', $revisions)->orWhereIn('transform_spec->plan->protection_revision_id', $revisions)
                    ->orWhereIn('transform_spec->outpaint->mask_revision_id', $revisions)->exists()) {
                return;
            }
            $tasks = DB::table('job_items as t')->where(fn ($q) => $q->where('t.inputs->mask_key', $mask->storage_key)
                ->orWhereIn('t.inputs->plan->protection_revision_id', $revisions)
                ->orWhereIn('t.inputs->transform->protection_revision_id', $revisions)->orWhereIn('t.inputs->transform->plan->protection_revision_id', $revisions));
            if ((clone $tasks)->whereNotIn('t.status', ['failed', 'skipped', 'succeeded', 'cancelled'])->exists()
                || (clone $tasks)->join('generation_runs as g', 'g.job_id', '=', 't.job_id')->whereNotIn('g.state', ['discarded', 'failed', 'cancelled', 'rejected'])->exists()
                || (clone $tasks)->join('job_attempts as a', 'a.item_id', '=', 't.id')
                    ->join('complete_receipts as r', 'r.attempt_id', '=', 'a.id')->join('studio_artifacts as image', 'image.receipt_id', '=', 'r.id')
                    ->whereNull('image.discarded_at')->exists()) {
                return;
            }
            foreach ($revisions as $revision) {
                // Frozen snapshots can refer to a revision in either the item or its nested transform.
                if (DB::table('dataset_revisions')->whereRaw('CAST(frozen_settings AS TEXT) LIKE ?', ['%"'.$revision.'"%'])->exists()) {
                    return;
                }
            }
            $storage->removeFile('artifacts', $mask->storage_key);
        }, 3);
    }
}
