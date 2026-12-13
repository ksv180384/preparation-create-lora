<?php

namespace Tests\Feature\Jobs;

use App\Modules\Integrations\Actions\ComfyWorkflow;
use App\Modules\Integrations\Models\GenerationRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ComfyWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_run_serializes_a_readable_message_for_old_and_unknown_errors(): void
    {
        $run = new GenerationRun;
        foreach (['COMFY_RUNTIME_CHANGED', 'FUTURE_FAILURE', null] as $code) {
            $run->error = $code;
            $result = $run->toArray();
            $this->assertSame($code, $result['error']);
            if ($code === null) {
                $this->assertNull($result['error_message']);
            } else {
                $this->assertMatchesRegularExpression('/[А-Яа-я]/u', $result['error_message']);
                $this->assertStringNotContainsString($code, $result['error_message']);
            }
        }
    }

    #[TestWith(['0.47.0'])]
    #[TestWith([null])]
    public function test_compatible_nodes_and_models_are_ready_regardless_of_reported_version(?string $version): void
    {
        $workflow = app(ComfyWorkflow::class);
        $responses = [];
        foreach ($workflow->definition()['graph'] as $node) {
            $type = $node['class_type'];
            foreach ($node['inputs'] as $name => $value) {
                $responses['*/object_info/'.$type][$type]['input']['required'][$name][0][] = $value;
            }
        }
        Http::fake(fn ($request) => Http::response(
            $request->url() === 'http://localhost/system_stats'
                ? ['system' => ['comfyui_version' => $version], 'devices' => []]
                : $responses['*'.parse_url($request->url(), PHP_URL_PATH)],
        ));
        $check = $workflow->check('http://localhost');
        $this->assertSame($version, $check['runtime']);
        $this->assertSame([], $check['problem_messages']);
        $this->assertTrue($check['ready']);
    }

    public function test_reachable_server_without_nodes_is_not_ready_and_client_graph_is_rejected(): void
    {
        Http::fake(['*/system_stats' => Http::response(['system' => ['comfyui_version' => '0.47.0'], 'devices' => []]), '*' => Http::response([])]);
        $result = app(ComfyWorkflow::class)->check('http://host.docker.internal:8188');
        $this->assertTrue($result['reachable']);
        $this->assertFalse($result['ready']);
        $this->assertSame('0.47.0', $result['runtime']);
        $this->assertContains('В ComfyUI отсутствует узел «Flux2Scheduler».', $result['problem_messages']);
        $this->assertContains('MISSING_NODE:Flux2Scheduler', $result['problems']);
        $this->withSession(['owner_id' => config('studio.owner_id')])->postJson('/api/integrations/comfy/check', ['graph' => ['any']])->assertUnprocessable();
    }
}
