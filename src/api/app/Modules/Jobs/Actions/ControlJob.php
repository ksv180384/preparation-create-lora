<?php

namespace App\Modules\Jobs\Actions;

use App\Modules\Integrations\Actions\GenerateBackground;
use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobAttempt;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Models\Collection;
use App\Support\UserFacingHttpException;
use Illuminate\Support\Facades\DB;

class ControlJob
{
    public function execute(string $owner, string $id, string $command): Job
    {
        return DB::transaction(function () use ($owner, $id, $command) {
            app(WorkQueue::class)->lock();
            $collections = Collection::where('owner_id', $owner)->select('id');
            $job = Job::whereIn('collection_id', $collections)->findOrFail($id);
            $items = JobItem::where('job_id', $id);
            if ($command === 'retry-failed') {
                throw_if((clone $items)->whereIn('stage', ['comfy_generate', 'comfy_recover'])->exists(), UserFacingHttpException::class, 409, 'Восстановите внешний запуск по его ID.');
                $failed = $items->where('status', 'failed')->orderBy('sequence')->get(['stage', 'resource_class', 'inputs', 'priority'])->toArray();
                abort_if($failed === [], 409);

                return app(CreateJob::class)->execute($job->collection_id, $failed, $id);
            }
            abort_if(in_array($job->status, ['completed', 'completed_with_errors', 'failed', 'cancelled'], true), 409);
            switch ($command) {
                case 'pause':
                    abort_unless($job->control === 'run', 409);
                    $job->control = 'pause_requested';
                    break;
                case 'resume':
                    abort_unless(in_array($job->control, ['pause_requested', 'paused'], true), 409);
                    $job->control = 'run';
                    break;
                case 'cancel':
                    $job->control = 'cancel_requested';
                    $run = GenerationRun::where('job_id', $id)->lockForUpdate()->first();
                    $remoteCanRun = $run && in_array($run->state, ['submitting', 'submitted', 'running', 'external_unknown', 'cancel_pending'], true);
                    if ($run) {
                        app(GenerateBackground::class)->change($run, $remoteCanRun ? 'cancel_pending' : 'cancelled', ['cancel_requested' => true]);
                    }
                    foreach (JobAttempt::whereIn('item_id', (clone $items)->select('id'))->where('status', 'running')->pluck('id') as $attempt) {
                        app(AllocateResource::class)->release($attempt, ! $run || $remoteCanRun);
                    }
                    JobAttempt::whereIn('item_id', (clone $items)->select('id'))->whereIn('status', ['running', 'publishing'])->update(['status' => 'cancelled']);
                    $items->whereNotIn('status', ['succeeded', 'skipped', 'failed', 'cancelled'])->update(['status' => 'cancelled']);
                    break;
                default: abort(404);
            }
            app(RefreshJob::class)->execute($job);

            return $job;
        });
    }
}
