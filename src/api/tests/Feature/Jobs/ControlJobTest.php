<?php

namespace Tests\Feature\Jobs;

use App\Modules\Jobs\Actions\ControlJob;
use App\Modules\Jobs\Actions\EndAttempt;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\JobAttempt;
use App\Modules\Jobs\Models\JobItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ControlJobTest extends TestCase
{
    use BuildsWork, RefreshDatabase;

    public function test_pause_expiry_stale_token_and_cancel(): void
    {
        $job = $this->job(3);
        $control = app(ControlJob::class);
        $owner = config('studio.owner_id');
        $control->execute($owner, $job->id, 'pause');
        $this->assertSame('paused', $job->fresh()->status);
        $this->assertNull($this->claim());
        $control->execute($owner, $job->id, 'resume');
        $a = $this->claim();
        JobItem::where('job_id', $job->id)->where('status', 'queued')->update(['status' => 'succeeded']);
        JobAttempt::whereKey($a['attempt_id'])->update(['lease_expires_at' => now()->subMinute()]);
        $this->assertNull($this->claim());
        $item = JobItem::findOrFail($a['item_id']);
        $this->assertSame('retry_wait', $item->status);
        $item->update(['available_at' => now()->subSecond()]);
        $b = $this->claim();
        $this->assertNotSame($a['attempt_id'], $b['attempt_id']);
        try {
            app(WorkQueue::class)->heartbeat($b['attempt_id'], $a['lease_token']);
            $this->fail('Stale token accepted on a live attempt');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->assertSame('continue', app(WorkQueue::class)->heartbeat($b['attempt_id'], $b['lease_token'])['control']);
        $control->execute($owner, $job->id, 'cancel');
        $this->assertSame(2, JobItem::where('status', 'succeeded')->count());
        $this->assertSame('cancelled', $job->fresh()->status);
        $this->expectException(HttpException::class);
        app(WorkQueue::class)->heartbeat($b['attempt_id'], $a['lease_token']);
    }

    public function test_retry_failed_creates_linked_job(): void
    {
        $job = $this->job();
        $a = $this->claim();
        app(EndAttempt::class)->fail($a['attempt_id'], $a['lease_token'], 'INVALID_INPUT', true);
        $next = app(ControlJob::class)->execute(config('studio.owner_id'), $job->id, 'retry-failed');
        $this->assertSame($job->id, $next->parent_id);
        $this->assertSame('failed', $job->fresh()->status);
        $this->assertSame(1, $next->total_items);
    }
}
