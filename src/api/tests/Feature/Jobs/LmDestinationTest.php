<?php

namespace Tests\Feature\Jobs;

use App\Modules\Integrations\Actions\CompleteLmRequest;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Library\Models\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LmDestinationTest extends TestCase
{
    use RefreshDatabase;

    public function test_remote_destination_requires_consent_to_the_exact_saved_address(): void
    {
        $owner = config('studio.owner_id');
        $this->withSession(['owner_id' => $owner]);
        $endpoint = '/api/integrations/lm-studio';
        $local = ['expected_version' => 0, 'base_url' => 'http://host.docker.internal:1234/v1', 'model' => 'fixture'];
        $this->putJson($endpoint, $local)->assertOk()->assertJsonPath('data.confirmed_external_url', null);

        $remote = [...$local, 'expected_version' => 1, 'base_url' => 'https://model.example.invalid/v1'];
        $this->putJson($endpoint, $remote)->assertUnprocessable();
        $this->putJson($endpoint, [...$remote, 'confirmed_external_url' => 'https://other.example.invalid/v1'])
            ->assertUnprocessable();
        $this->putJson($endpoint, [...$remote, 'confirmed_external_url' => $remote['base_url']])
            ->assertOk()->assertJsonPath('data.confirmed_external_url', $remote['base_url']);

        $collection = Collection::factory()->create(['owner_id' => $owner]);
        $queue = '/api/collections/'.$collection->id.'/lm-studio/check';
        $this->postJson($queue)->assertAccepted();
        // Pre-upgrade settings and tasks must also pass the gate before a worker receives anything.
        DB::table('lm_settings')->where('owner_id', $owner)->where('version', 2)->update(['confirmed_external_url' => null]);
        $this->postJson($queue)->assertUnprocessable();
        $worker = (string) Str::uuid();
        DB::table('studio_workers')->insert(['id' => $worker, 'stages' => '["lm_check"]', 'last_seen_at' => now()]);
        $claim = app(WorkQueue::class)->claim($worker, ['lm_check']);
        $this->assertNotNull($claim);
        $this->expectException(ValidationException::class);
        app(CompleteLmRequest::class)->settings($claim['attempt_id'], $claim['lease_token']);
    }
}
