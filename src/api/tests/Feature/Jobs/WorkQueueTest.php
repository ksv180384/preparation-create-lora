<?php

namespace Tests\Feature\Jobs;

use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\JobAttempt;
use App\Modules\Library\Models\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_claim_is_exclusive_and_heartbeat_renews(): void
    {
        $job = app(CreateJob::class)->execute(Collection::factory()->create()->id, [['stage' => 'fixture', 'resource_class' => 'cpu', 'inputs' => []]]);
        $worker = (string) Str::uuid();
        DB::table('studio_workers')->insert(['id' => $worker, 'stages' => '["fixture"]', 'last_seen_at' => now()]);
        $queue = app(WorkQueue::class);
        $claim = $queue->claim($worker, ['fixture']);
        $this->assertSame($job->id, $claim['correlation_id']);
        $this->assertNull($queue->claim($worker, ['fixture']));
        $attempt = JobAttempt::findOrFail($claim['attempt_id']);
        $attempt->update(['lease_expires_at' => now()->addSeconds(5)]);
        $result = $queue->heartbeat($attempt->id, $claim['lease_token']);
        $this->assertSame('continue', $result['control']);
        $this->assertTrue($attempt->fresh()->lease_expires_at->gt(now()->addSeconds(50)));
    }
}
