<?php

namespace App\Modules\Jobs\Actions;

use App\Modules\Integrations\Actions\GenerateBackground;
use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobAttempt;
use App\Modules\Jobs\Models\JobItem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ReconcilePublications
{
    public function __construct(private PublishResult $publish) {}

    public function execute(): int
    {
        $receipts = DB::table('complete_receipts as r')->join('job_attempts as a', 'a.id', '=', 'r.attempt_id')
            ->where('a.status', 'publishing')->where('r.created_at', '<=', now()->subMinutes(5))
            ->orderBy('r.created_at')->limit(25)->get(['r.id', 'r.attempt_id']);
        foreach ($receipts as $receipt) {
            try {
                $this->publish->execute($receipt->id);
            } catch (RuntimeException|InvalidArgumentException $exception) {
                if ($exception instanceof QueryException) {
                    throw $exception;
                }
                report($exception);
                DB::transaction(function () use ($receipt) {
                    app(WorkQueue::class)->lock();
                    $attempt = JobAttempt::findOrFail($receipt->attempt_id);
                    if ($attempt->status !== 'publishing') {
                        return;
                    }
                    $item = JobItem::findOrFail($attempt->item_id);
                    $run = GenerationRun::where('job_id', $item->job_id)->where('state', 'fetched')->lockForUpdate()->first();
                    if ($run) {
                        app(GenerateBackground::class)->change($run, 'failed', ['error' => 'PUBLICATION_DEADLINE']);
                    }
                    $item->transition('failed');
                    $attempt->update(['status' => 'failed', 'failure_code' => 'PUBLICATION_DEADLINE']);
                    app(RefreshJob::class)->execute(Job::findOrFail($item->job_id));
                });
            }
        }

        return $receipts->count();
    }
}
