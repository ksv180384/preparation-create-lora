<?php

namespace Tests\Feature\Jobs;

use App\Modules\Integrations\Actions\ReconcileGeneration;
use App\Modules\Integrations\Models\GenerationRun;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComfyCancelTest extends TestCase
{
    public function test_running_prompt_uses_only_its_own_cancel_endpoint(): void
    {
        $id = (string) Str::uuid();
        $run = \Mockery::mock(GenerationRun::class)->makePartial();
        $run->forceFill(['id' => $id, 'base_url' => 'http://localhost:8188', 'state' => 'cancel_pending', 'cancel_requested' => true]);
        $run->shouldReceive('refresh')->andReturnSelf();
        Http::fake([
            '*/history/*' => Http::response([]),
            '*/queue' => Http::response(['queue_running' => [[0, $id, [], ['client_id' => $id]]]]),
            '*/api/jobs/'.$id.'/cancel' => Http::response([], 404),
        ]);
        app(ReconcileGeneration::class)->check($run);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'http://localhost:8188/api/jobs/'.$id.'/cancel');
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/interrupt'));
        $this->assertSame('cancel_pending', $run->state);
    }

    public function test_foreign_running_and_pending_prompts_never_receive_an_interrupt_or_delete(): void
    {
        $id = (string) Str::uuid();
        $run = \Mockery::mock(GenerationRun::class)->makePartial();
        $run->forceFill(['id' => $id, 'base_url' => 'http://localhost:8188', 'state' => 'cancel_pending', 'cancel_requested' => true]);
        $run->shouldReceive('refresh')->andReturnSelf();
        $foreign = [0, (string) Str::uuid(), [], ['client_id' => 'another-client']];
        $spoof = [0, $id, [], ['client_id' => 'another-client']];
        Http::fake(['*/history/*' => Http::response([]), '*/queue' => Http::response(['queue_running' => [$foreign], 'queue_pending' => [$spoof]])]);
        app(ReconcileGeneration::class)->check($run);
        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST');
    }
}
