<?php

namespace Tests\Feature\Jobs;

use App\Modules\Realtime\Actions\PublishOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OutboxTest extends TestCase
{
    use BuildsWork,RefreshDatabase;

    public function test_transaction_rollback_unavailable_receiver_and_retry(): void
    {
        DB::beginTransaction();
        $this->job();
        DB::rollBack();
        $this->assertDatabaseCount('outbox_events', 0);
        $job = $this->job();
        Http::fakeSequence()->pushStatus(503)->pushStatus(200);
        $publisher = app(PublishOutbox::class);
        $this->assertSame(1, $publisher->execute());
        $this->assertDatabaseHas('outbox_events', ['status' => 'pending', 'attempt_count' => 1]);
        $this->assertSame('queued', $job->fresh()->status);
        $this->assertSame(0, $publisher->execute());
        DB::table('outbox_events')->update(['available_at' => now()->subSecond()]);
        $this->assertSame(1, $publisher->execute());
        $this->assertDatabaseHas('outbox_events', ['status' => 'delivered', 'attempt_count' => 2]);
    }
}
