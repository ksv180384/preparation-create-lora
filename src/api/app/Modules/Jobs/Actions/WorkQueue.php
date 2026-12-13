<?php

namespace App\Modules\Jobs\Actions;

use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobAttempt;
use App\Modules\Jobs\Models\JobItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WorkQueue
{
    /** All commands acquire the scheduler row first, including cancellation and publication. */
    public function lock(): CarbonImmutable
    {
        DB::table('scheduler_gates')->where('id', 1)->lockForUpdate()->firstOrFail();
        $clock = DB::getDriverName() === 'pgsql' ? 'clock_timestamp()' : 'CURRENT_TIMESTAMP';

        return CarbonImmutable::parse(DB::selectOne("SELECT $clock AS clock")->clock, 'UTC');
    }

    public function claim(string $worker, array $stages): ?array
    {
        return DB::transaction(function () use ($worker, $stages) {
            $now = $this->lock();
            if (is_file(config('studio.storage_root').'/.backup-maintenance')) {
                return null;
            }
            app(EndAttempt::class)->expire($now);
            $registered = DB::table('studio_workers')->where('id', $worker)->firstOrFail();
            $allowed = array_intersect($stages, json_decode($registered->stages, true, flags: JSON_THROW_ON_ERROR));
            $resources = app(AllocateResource::class);
            $item = $resources->next($allowed, $now);
            if (! $item) {
                return null;
            }
            $token = Str::random(64);
            $item->transition('running');
            $item->increment('attempt_count');
            $attempt = JobAttempt::create([
                'item_id' => $item->id,
                'number' => $item->attempt_count,
                'worker_id' => $worker,
                'token_hash' => hash('sha256', $token),
                'lease_expires_at' => $now->addSeconds(60),
                'status' => 'running',
            ]);
            $job = Job::findOrFail($item->job_id);
            DB::afterCommit(fn () => Log::channel('operations')->info('attempt.claimed', ['correlation_id' => $job->id, 'job_id' => $job->id, 'item_id' => $item->id, 'attempt_id' => $attempt->id]));
            $resources->acquire($item, $job->collection_id, $attempt->id);
            app(RefreshJob::class)->execute($job);

            return [
                'attempt_id' => $attempt->id,
                'item_id' => $item->id,
                'lease_token' => $token,
                'lease_expires_at' => $attempt->lease_expires_at->toISOString(),
                'input_fingerprint' => $item->input_fingerprint,
                'stage' => $item->stage,
                'resource_class' => $item->resource_class,
                'inputs' => (object) $item->inputs,
                'correlation_id' => $item->job_id,
            ];
        });
    }

    public function active(string $id, string $token, CarbonImmutable $now): JobAttempt
    {
        $attempt = JobAttempt::findOrFail($id);
        abort_unless(hash_equals($attempt->token_hash, hash('sha256', $token)) && $attempt->status === 'running' && $attempt->lease_expires_at->gt($now), 409);

        return $attempt;
    }

    public function heartbeat(string $id, string $token): array
    {
        return DB::transaction(function () use ($id, $token) {
            $now = $this->lock();
            $attempt = $this->active($id, $token, $now);
            $item = JobItem::findOrFail($attempt->item_id);
            $job = Job::findOrFail($item->job_id);
            $attempt->update(['lease_expires_at' => $now->addSeconds(60)]);

            return [
                'lease_expires_at' => $attempt->lease_expires_at->toISOString(),
                'control' => match ($job->control) {
                    'run' => 'continue','cancel_requested' => 'cancel', default => 'pause_after_stage'
                },
            ];
        });
    }
}
