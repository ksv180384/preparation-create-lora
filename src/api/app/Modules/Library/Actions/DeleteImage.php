<?php

namespace App\Modules\Library\Actions;

use App\Modules\Jobs\Actions\RefreshJob;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\Job;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Realtime\Actions\RecordEvent;
use App\Support\Storage\StudioStorage;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class DeleteImage
{
    public function __construct(private StudioStorage $storage) {}

    public function request(string $owner, string $id, int $version): bool
    {
        DB::transaction(function () use ($owner, $id, $version) {
            app(WorkQueue::class)->lock();
            $asset = ImageAsset::withTrashed()->whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))
                ->lockForUpdate()->findOrFail($id);
            if (DB::table('pending_image_deletions')->where('asset_id', $id)->exists()) {
                return;
            }
            VersionConflict::check($asset->version, $version);
            $published = DB::table('dataset_revision_items as i')
                ->join('dataset_revisions as r', 'r.id', '=', 'i.revision_id')
                ->join('dataset_drafts as d', 'd.id', '=', 'r.draft_id')
                ->where('i.asset_id', $id)->whereNotNull('r.published_at')
                ->orderByDesc('r.published_at')->first(['d.name', 'r.revision_number']);
            if ($published) {
                throw ValidationException::withMessages([
                    'image' => "Кадр входит в опубликованный набор «{$published->name}», версия {$published->revision_number}. Удаление недоступно.",
                ]);
            }
            DB::table('pending_image_deletions')->insert(['asset_id' => $id]);
            $asset->deleted_at = now();
            $asset->version++;
            $asset->save();
            app(RecordEvent::class)->execute('asset.updated', 'asset', $id, $asset->version, $asset->collection_id, ['trashed' => true]);
        }, 3);

        return $this->finish($id);
    }

    /** The durable request remains queued across active leases, restarts and disk errors. */
    public function finish(string $id): bool
    {
        try {
            return DB::transaction(function () use ($id) {
                app(WorkQueue::class)->lock();
                if (! DB::table('pending_image_deletions')->where('asset_id', $id)->exists()) {
                    return true;
                }
                $asset = ImageAsset::withTrashed()->lockForUpdate()->findOrFail($id);
                $tasks = DB::table('job_items')->where('inputs->asset_id', $id)->get(['id', 'job_id', 'status']);
                $attempts = DB::table('job_attempts')->whereIn('item_id', $tasks->pluck('id'))->pluck('id');
                if ($tasks->whereIn('status', ['running', 'publishing'])->isNotEmpty()
                    || DB::table('resource_leases')->whereIn('attempt_id', $attempts)->exists()) {
                    return false;
                }
                $this->removeDraftData($asset);
                $files = $this->removeMasks($id);
                $this->removeBatchEntries($asset);
                foreach (['asset_outputs', 'asset_analyses', 'person_review_events', 'import_items'] as $table) {
                    DB::table($table)->where('asset_id', $id)->delete();
                }
                $files = [...$files, ...$this->removeJobs($tasks->pluck('id')->all(), $tasks->pluck('job_id')->all(), $attempts->all())];
                $source = $asset->sourceFile()->firstOrFail();
                $this->storage->lockContent($source->sha256);
                $asset->forceDelete();
                if (! ImageAsset::withTrashed()->where('source_file_id', $source->id)->exists()) {
                    $source->delete();
                    $files[] = ['originals', substr($source->storage_key, strlen('originals/'))];
                }
                foreach ($files as [$area, $key]) {
                    $path = $this->storage->path($area, $key);
                    if (is_file($path) && ! unlink($path)) {
                        throw new RuntimeException('Cannot remove image file');
                    }
                }

                return true;
            }, 3);
        } catch (Throwable $error) {
            report($error);

            return false;
        }
    }

    private function removeDraftData(ImageAsset $asset): void
    {
        $id = $asset->id;
        $frames = DB::table('draft_items')->where('asset_id', $id)->lockForUpdate()->get(['id', 'draft_id']);
        $runs = DB::table('generation_runs')->whereIn('draft_item_id', $frames->pluck('id'))->orWhere('scene_asset_id', $id)->pluck('id');
        $qa = DB::table('result_qas')->whereIn('run_id', $runs)->pluck('id');
        DB::table('generation_reviews')->whereIn('qa_id', $qa)->delete();
        DB::table('result_qas')->whereIn('id', $qa)->delete();
        DB::table('generation_runs')->whereIn('id', $runs)->delete();

        $asset->forceFill(['base_caption_revision_id' => null, 'active_protection_id' => null, 'confirmed_protection_id' => null])->save();
        DB::table('draft_items')->where('asset_id', $id)->update(['active_caption_id' => null, 'protection_revision_id' => null]);
        $captions = DB::table('caption_revisions')->where('asset_id', $id);
        DB::table('caption_proposals')->whereIn('caption_revision_id', (clone $captions)->select('id'))->delete();
        $captions->delete();
        DB::table('draft_items')->where('asset_id', $id)->delete();
        DB::table('dataset_drafts')->whereIn('id', $frames->pluck('draft_id'))
            ->whereNotIn('id', DB::table('draft_items')->select('draft_id'))
            ->whereNotIn('id', DB::table('dataset_revisions')->select('draft_id'))->delete();

        $owner = $asset->collection()->value('owner_id');
        $scopes = ["frame-plan:$owner:$id", "source-caption:$owner:$id", "apply-source-caption:$owner:$id"];
        foreach ($frames as $frame) {
            $scopes[] = "outpaint:$owner:$frame->id";
            $scopes[] = "caption:$owner:$frame->id";
        }
        DB::table('idempotency_records')->whereIn('scope', $scopes)->delete();
    }

    private function removeMasks(string $id): array
    {
        $files = [];
        $maskIds = DB::table('protection_revisions')->where('asset_id', $id)->pluck('mask_artifact_id');
        DB::table('protection_revisions')->where('asset_id', $id)->delete();
        foreach (DB::table('mask_artifacts')->whereIn('id', $maskIds)->orderBy('sha256')->get() as $mask) {
            $this->storage->lockContent($mask->sha256);
            if (! DB::table('protection_revisions')->where('mask_artifact_id', $mask->id)->exists()) {
                DB::table('mask_artifacts')->where('id', $mask->id)->delete();
                $files[] = ['artifacts', $mask->storage_key];
            }
        }

        return $files;
    }

    private function removeJobs(array $itemIds, array $jobIds, array $attempts): array
    {
        $files = [];
        $receipts = DB::table('complete_receipts')->whereIn('attempt_id', $attempts)->get();
        $artifacts = DB::table('studio_artifacts')->whereIn('receipt_id', $receipts->pluck('id'))->get();
        foreach ($artifacts as $artifact) {
            $files[] = ['artifacts', $artifact->storage_key];
        }
        DB::table('artifacts')->whereIn('id', $artifacts->pluck('id'))->delete();
        DB::table('studio_artifacts')->whereIn('id', $artifacts->pluck('id'))->delete();
        foreach ($receipts as $receipt) {
            $files[] = ['attempts', $receipt->attempt_id.'/'.$receipt->filename];
        }
        foreach ($attempts as $attempt) {
            $files[] = ['attempts', $attempt.'/result.png'];
            $files[] = ['attempts', $attempt.'/comfy.png'];
        }
        foreach (['complete_receipts', 'analysis_receipts', 'lm_results'] as $table) {
            DB::table($table)->whereIn('attempt_id', $attempts)->delete();
        }
        DB::table('job_attempts')->whereIn('id', $attempts)->delete();
        DB::table('job_items')->whereIn('id', $itemIds)->delete();
        foreach (Job::whereIn('id', $jobIds)->get() as $job) {
            $remaining = DB::table('job_items')->where('job_id', $job->id)->count();
            if ($remaining) {
                $job->update(['total_items' => $remaining]);
                app(RefreshJob::class)->execute($job);
            } else {
                DB::table('studio_jobs')->where('parent_id', $job->id)->update(['parent_id' => null]);
                $job->delete();
            }
        }

        return $files;
    }

    private function removeBatchEntries(ImageAsset $asset): void
    {
        $batches = DB::table('caption_batches')->where('collection_id', $asset->collection_id)
            ->whereJsonContains('entries', [['id' => $asset->id]])->lockForUpdate()->get();
        foreach ($batches as $batch) {
            $entries = collect(json_decode($batch->entries, true, flags: JSON_THROW_ON_ERROR))
                ->reject(fn (array $row) => $row['id'] === $asset->id)->values();
            $query = DB::table('caption_batches')->where('id', $batch->id);
            if ($entries->isEmpty()) {
                $query->delete();
            } else {
                $query->update(['entries' => $entries->toJson(), 'updated_at' => now()]);
            }
        }
    }
}
