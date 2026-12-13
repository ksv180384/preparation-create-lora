<?php

namespace App\Modules\Jobs\Actions;

use App\Modules\Integrations\Actions\GenerateBackground;
use App\Modules\Integrations\Actions\LmCircuit;
use App\Modules\Integrations\Actions\ReconcileLmGpu;
use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobAttempt;
use App\Modules\Jobs\Models\JobItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class EndAttempt
{
    public function __construct(private RefreshJob $refresh) {}

    public function expire(CarbonImmutable $now): void
    {
        foreach (JobAttempt::where('status', 'running')->where('lease_expires_at', '<=', $now)->orderBy('id')->limit(100)->get() as $attempt) {
            $this->end($attempt, $now, 'LEASE_EXPIRED', true);
        }
    }

    public function fail(string $id, string $token, string $code, bool $retryable, int $delay = 0): void
    {
        DB::transaction(function () use ($id, $token, $code, $retryable, $delay) {
            $queue = app(WorkQueue::class);
            $now = $queue->lock();
            $this->end($queue->active($id, $token, $now), $now, $code, $retryable, $delay);
        });
    }

    private function end(JobAttempt $attempt, CarbonImmutable $now, string $code, bool $retryable, int $delay = 0): void
    {
        $item = JobItem::findOrFail($attempt->item_id);
        $attempt->update(['status' => $code === 'LEASE_EXPIRED' ? 'expired' : 'failed', 'failure_code' => $code]);
        $hold = in_array($code, ['LEASE_EXPIRED', 'READ_TIMEOUT', 'UNKNOWN_INFERENCE', 'OOM'], true);
        if (in_array($item->stage, ['comfy_generate', 'comfy_recover'], true)) {
            $run = GenerationRun::lockForUpdate()->findOrFail($item->inputs['run_id']);
            $unknown = in_array($run->state, ['submitting', 'submitted', 'running', 'recovering', 'fetched'], true) && in_array($code, ['UNKNOWN_INFERENCE', 'LEASE_EXPIRED', 'READ_TIMEOUT'], true);
            app(GenerateBackground::class)->change($run, $unknown ? 'external_unknown' : 'failed', ['error' => $code, 'attempt_id' => $attempt->id]);
            $retryable = false;
            $hold = $unknown && $item->resource_class === 'gpu';
        }
        $uncertain = app(AllocateResource::class)->release($attempt->id, $hold);
        $retry = ! $uncertain && $retryable && $item->attempt_count < 3 && in_array($code, ['LEASE_EXPIRED', 'CONNECT_FAILED', 'RATE_LIMIT', 'TEMPORARY_SERVER'], true);
        if (str_starts_with($item->stage, 'lm_') && $retryable && ! $uncertain) {
            app(LmCircuit::class)->failed($item, Job::findOrFail($item->job_id)->collection_id, $now, $delay);
        }
        if ($uncertain && $item->attempt_count < 3 && ReconcileLmGpu::supports($item->stage, $code)) {
            $retry = true;
        }
        if ($retry) {
            $item->available_at = $now->addSeconds(max($delay, 2 ** $item->attempt_count + random_int(0, 3)));
        }
        $item->transition($retry ? 'retry_wait' : 'failed');
        $this->refresh->execute(Job::findOrFail($item->job_id));
    }
}
