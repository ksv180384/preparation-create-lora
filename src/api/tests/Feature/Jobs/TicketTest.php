<?php

namespace Tests\Feature\Jobs;

use App\Modules\Library\Models\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use BuildsWork,RefreshDatabase;

    public function test_session_only_receives_authorized_rooms(): void
    {
        config(['studio.ticket_secret' => str_repeat('k', 48), 'studio.event_token' => 'secret-for-events']);
        $job = $this->job();
        $rooms = ['collection:'.$job->collection_id, 'job:'.$job->id, 'owner:notifications'];
        $this->postJson('/api/realtime/ticket', ['rooms' => $rooms])->assertUnauthorized();
        $this->getJson('/api/bootstrap')->assertOk();
        $response = $this->postJson('/api/realtime/ticket', ['rooms' => $rooms])->assertOk();
        $ticket = $response->json('data.ticket');
        [$head,$body,$sig] = explode('.', $ticket);
        $claims = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        $this->assertSame(300, $claims['exp'] - $claims['iat']);
        $this->assertSame($rooms, $claims['rooms']);
        $this->assertStringNotContainsString('secret-for-events', $response->getContent());
        $this->assertNotSame($ticket, $this->postJson('/api/realtime/ticket', ['rooms' => $rooms])->json('data.ticket'));
        $foreign = Collection::factory()->create();
        $this->postJson('/api/realtime/ticket', ['rooms' => ['collection:'.$foreign->id]])->assertForbidden();
        $this->postJson('/api/realtime/ticket', ['rooms' => ['internal:events']])->assertForbidden();
    }
}
