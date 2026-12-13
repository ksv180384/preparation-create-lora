<?php

namespace Tests\Feature\Jobs;

use App\Modules\Integrations\Actions\ConfigureLmStudio;
use App\Modules\Integrations\Actions\QueueLmRequest;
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

class LmRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_fresh_idle_evidence_releases_the_same_lm_attempt_and_the_original_caption_resumes(): void
    {
        $owner = config('studio.owner_id');
        $collection = Collection::factory()->create(['owner_id' => $owner]);
        $settings = ['expected_version' => 0, 'model' => 'vision', 'base_url' => 'http://host.docker.internal:1234/v1'];
        app(ConfigureLmStudio::class)->save($owner, $settings);
        $job = app(QueueLmRequest::class)->execute($owner, $collection->id, 'lm_caption', ['frame_crop_version' => 1]);
        app(ConfigureLmStudio::class)->save($owner, [...$settings, 'expected_version' => 1, 'model' => 'other']);
        $worker = (string) Str::uuid();
        DB::table('studio_workers')->insert(['id' => $worker, 'stages' => '["lm_caption"]', 'last_seen_at' => now()]);
        $claim = fn () => app(WorkQueue::class)->claim($worker, ['lm_caption']);
        $first = $claim();
        $this->getJson('/internal/lm-recovery')->assertUnauthorized();
        config(['studio.worker_token' => 'test-worker']);
        $this->withToken('test-worker')->getJson('/internal/lm-recovery')->assertNoContent();
        app(EndAttempt::class)->fail($first['attempt_id'], $first['lease_token'], 'READ_TIMEOUT', false);
        $probe = $this->getJson('/internal/lm-recovery')->assertOk()->assertJsonPath('model', 'vision')->json();
        $target = '/internal/attempts/'.$first['attempt_id'].'/lm-idle';
        $evidence = ['status' => 'idle', 'queued' => 0, 'model' => 'vision', 'comfy_url' => $probe['comfy_url'],
            'comfy_status' => 'empty', 'issued_at' => $probe['issued_at'], 'last_used_ms' => $probe['started_ms']];
        $this->postJson($target, [...$evidence, 'queued' => 1])->assertUnprocessable();
        $this->postJson($target, [...$evidence, 'model' => 'other'])->assertConflict();
        $this->postJson($target, [...$evidence, 'issued_at' => $probe['issued_at'] - 60])->assertConflict();
        $this->postJson($target, [...$evidence, 'last_used_ms' => $probe['started_ms'] - 1])->assertConflict();
        JobItem::findOrFail($first['item_id'])->update(['available_at' => now()->subSecond()]);
        $this->assertNull($claim());
        $this->postJson($target, $evidence)->assertNoContent();
        $next = $claim();
        $this->assertSame($job->id, $next['correlation_id']);
        $this->assertNotSame($first['attempt_id'], $next['attempt_id']);
        $this->postJson($target, $evidence)->assertNoContent();
        $this->assertDatabaseHas('resource_leases', ['attempt_id' => $next['attempt_id'], 'state' => 'active']);
        $this->postJson('/internal/attempts/'.$next['attempt_id'].'/lm-result', [
            'lease_token' => $next['lease_token'], 'result' => ['caption' => 'A test image'], 'private_response' => 'fixture',
        ])->assertNoContent();
        $this->withSession(['owner_id' => $owner])->getJson("/api/lm-requests/$job->id")->assertOk()
            ->assertJsonPath('data.status', 'succeeded')->assertJsonPath('data.result.caption', 'A test image');
    }

    public function test_lm_evidence_cannot_release_an_uncertain_comfy_attempt(): void
    {
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        app(CreateJob::class)->execute($collection->id, [['stage' => 'comfy_generate', 'resource_class' => 'gpu', 'inputs' => []]]);
        $worker = (string) Str::uuid();
        DB::table('studio_workers')->insert(['id' => $worker, 'stages' => '["comfy_generate"]', 'last_seen_at' => now()]);
        $comfy = app(WorkQueue::class)->claim($worker, ['comfy_generate']);
        app(AllocateResource::class)->release($comfy['attempt_id'], true);
        config(['studio.worker_token' => 'test-worker']);
        $this->withToken('test-worker')->getJson('/internal/lm-recovery')->assertNoContent();
        $this->postJson('/internal/attempts/'.$comfy['attempt_id'].'/lm-idle', [
            'model' => 'vision', 'issued_at' => now()->timestamp, 'last_used_ms' => now()->getTimestampMs(),
            'status' => 'idle', 'queued' => 0, 'comfy_url' => 'http://localhost:8188', 'comfy_status' => 'empty',
        ])->assertNoContent();
        $this->assertDatabaseHas('resource_leases', ['state' => 'uncertain', 'attempt_id' => $comfy['attempt_id']]);
    }
}
