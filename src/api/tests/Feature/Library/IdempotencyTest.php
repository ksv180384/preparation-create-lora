<?php

namespace Tests\Feature\Library;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_replay_preserves_original_response_and_changed_payload_conflicts(): void
    {
        $this->getJson('/api/bootstrap')->assertOk();
        $url = '/api/collections';
        $headers = ['Idempotency-Key' => 'same-create'];
        $first = $this->postJson($url, ['name' => 'A', 'description' => 'one'], $headers)->assertCreated();
        $this->patchJson($url.'/'.$first->json('data.id'), ['name' => 'B', 'expected_version' => 1])->assertOk();
        $again = $this->postJson($url, ['description' => 'one', 'name' => 'A'], $headers)->assertCreated();
        $this->assertSame($first->getContent(), $again->getContent());
        $this->postJson($url, ['name' => 'C'], $headers)->assertConflict()->assertJsonPath('error.code', 'IDEMPOTENCY_CONFLICT');
        $this->postJson($url, ['name' => ''], $headers)->assertConflict();
        $this->assertDatabaseCount('collections', 1);
        $this->assertDatabaseCount('idempotency_records', 1);
    }

    public function test_failed_transaction_does_not_consume_a_key_and_expiry_allows_a_new_command(): void
    {
        $this->getJson('/api/bootstrap')->assertOk();
        $url = '/api/collections';
        $headers = ['Idempotency-Key' => 'retry'];
        $this->postJson($url, ['name' => ''], $headers)->assertUnprocessable();
        $this->assertDatabaseCount('idempotency_records', 0);
        $this->postJson($url, ['name' => 'fixed'], $headers)->assertCreated();
        $this->travel(25)->hours();
        $this->postJson($url, ['name' => 'new'], $headers)->assertCreated();
        $this->assertDatabaseCount('collections', 2);
    }
}
