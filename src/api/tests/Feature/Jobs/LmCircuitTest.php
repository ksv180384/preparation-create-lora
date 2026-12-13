<?php

namespace Tests\Feature\Jobs;

use App\Modules\Integrations\Actions\LmCircuit;
use App\Modules\Jobs\Actions\AllocateResource;
use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Jobs\Actions\EndAttempt;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Models\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LmCircuitTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_slot_uncertainty_and_single_recovery_probe(): void
    {
        $owner = config('studio.owner_id');
        $worker = (string) Str::uuid();
        $stages = ['lm_vision', 'lm_caption', 'lm_check', 'normalize'];
        DB::table('studio_workers')->insert(['id' => $worker, 'stages' => json_encode($stages), 'last_seen_at' => now()]);
        $inputs = ['settings_id' => (string) Str::uuid(), 'settings_version' => 1];
        $enqueue = function ($stage, $gpu) use ($owner, $inputs) {
            $c = Collection::factory()->create(['owner_id' => $owner]);

            return app(CreateJob::class)->execute($c->id, [['stage' => $stage, 'resource_class' => $gpu ? 'gpu' : 'cpu', 'inputs' => $inputs]]);
        };
        $claim = fn ($s) => app(WorkQueue::class)->claim($worker, $s);
        $firstCaption = $enqueue('lm_caption', true);
        $secondCaption = $enqueue('lm_caption', true);
        $enqueue('lm_vision', true);
        $enqueue('normalize', false);
        $first = $claim(['lm_caption']);
        $waiting = $first['correlation_id'] === $firstCaption->id ? $secondCaption : $firstCaption;
        $statusUrl = "/api/lm-requests/$waiting->id";
        $this->withSession(['owner_id' => $owner])->getJson($statusUrl)->assertOk()->assertJsonPath('data.gpu_wait_message', null);
        $this->assertNull($claim(['lm_vision']));
        $this->assertSame('normalize', $claim(['normalize'])['stage']);
        app(EndAttempt::class)->fail($first['attempt_id'], $first['lease_token'], 'OOM', false);
        $this->assertSame($first['attempt_id'], app(LmCircuit::class)->state($owner)['uncertain']);
        $blocked = $this->getJson($statusUrl)->assertOk()->assertJsonPath('data.status', 'queued');
        $this->assertStringContainsString('освободите GPU', $blocked->json('data.gpu_wait_message'));
        $this->assertNull($claim(['lm_vision']));
        app(AllocateResource::class)->confirmStopped($owner, $first['attempt_id']);
        $this->getJson($statusUrl)->assertOk()->assertJsonPath('data.gpu_wait_message', null);
        $next = $claim(['lm_vision']);
        $this->assertSame('lm_vision', $next['stage']);
        app(EndAttempt::class)->fail($next['attempt_id'], $next['lease_token'], 'READ_TIMEOUT', false);
        $this->assertNull($claim(['lm_caption']));
        for ($n = 0; $n < 3; $n++) {
            $enqueue('lm_check', false);
            $x = $claim(['lm_check']);
            app(EndAttempt::class)->fail($x['attempt_id'], $x['lease_token'], 'RATE_LIMIT', true, 90);
            $this->assertTrue(JobItem::findOrFail($x['item_id'])->available_at->greaterThan(now()->addSeconds(85)));
        }
        $this->assertNull($claim(['lm_check']));
        DB::table('lm_circuit')->update(['until' => now()->subSecond()]);
        $this->assertSame('lm_check', $claim(['lm_check'])['stage']);
        $this->assertNull($claim(['lm_check']));
    }
}
