<?php

namespace Tests\Feature\Jobs;

use App\Modules\Jobs\Actions\AllocateResource;
use App\Modules\Jobs\Actions\EndAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ResourceLeaseTest extends TestCase
{
    use BuildsWork,RefreshDatabase;

    public function test_global_limits_and_uncertain_gpu(): void
    {
        $first = $this->job(3, 'gpu');
        $a = $this->claim();
        $this->job(2, 'gpu');
        $this->assertNull($this->claim());
        $this->job(3);
        $this->assertSame('cpu', $this->claim()['resource_class']);
        $this->assertSame('cpu', $this->claim()['resource_class']);
        $this->assertNull($this->claim());
        app(EndAttempt::class)->fail($a['attempt_id'], $a['lease_token'], 'READ_TIMEOUT', true);
        $this->assertSame('uncertain', DB::table('resource_leases')->where('slot', 'gpu-1')->value('state'));
        $this->assertNull($this->claim());
        app(AllocateResource::class)->confirmStopped(config('studio.owner_id'), $a['attempt_id']);
        $b = $this->claim();
        $this->assertNotSame($first->id, $b['correlation_id']);
        $this->assertSame('gpu', $b['resource_class']);
    }
}
