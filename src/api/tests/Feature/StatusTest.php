<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StatusTest extends TestCase
{
    public function test_diagnostics_stay_available_when_realtime_is_offline(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        $this->getJson('/api/health')->assertOk()
            ->assertJsonPath('data.database', 'available')
            ->assertJsonPath('data.realtime', 'unavailable');
        $this->getJson('/ready')->assertOk()->assertJsonPath('status', 'ready');
    }

    public function test_bootstrap_creates_a_local_session(): void
    {
        $this->getJson('/api/bootstrap')->assertOk()
            ->assertCookie(config('session.cookie'))
            ->assertJsonPath('data.capabilities', ['health', 'collections', 'draft_captions']);
    }

    public function test_api_errors_include_a_correlation_id(): void
    {
        $response = $this->getJson('/api/missing')->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
        $this->assertNotEmpty($response->headers->get('X-Correlation-Id'));
        $response->assertJsonPath('error.correlation_id', $response->headers->get('X-Correlation-Id'));
    }
}
