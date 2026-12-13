<?php

namespace App\Modules\Jobs\Actions;

use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Realtime\Actions\RecordEvent;

class RefreshJob
{
    public function counts(Job $job): array
    {
        return JobItem::where('job_id', $job->id)->selectRaw('status, count(*) as amount')->groupBy('status')->pluck('amount', 'status')->map(fn ($n) => (int) $n)->all();
    }

    public function execute(Job $job): void
    {
        $counts = $this->counts($job);
        $success = ($counts['succeeded'] ?? 0) + ($counts['skipped'] ?? 0);
        $fail = $counts['failed'] ?? 0;
        $active = ($counts['running'] ?? 0) + ($counts['publishing'] ?? 0);
        $status = match (true) {
            $job->control === 'cancel_requested' => 'cancelled',
            $success + $fail === $job->total_items => $fail === 0 ? 'completed' : ($success > 0 ? 'completed_with_errors' : 'failed'),
            $job->control !== 'run' && $active === 0 => 'paused',
            $active > 0 => 'running',
            isset($counts['waiting_resource']) => 'waiting_resource',
            default => 'queued',
        };
        $job->update([
            'status' => $status,
            'control' => $status === 'paused' ? 'paused' : $job->control,
            'version' => $job->version + 1,
        ]);
        app(RecordEvent::class)->job($job, $success);
    }
}
