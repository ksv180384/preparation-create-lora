<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Library\Models\Owner;
use App\Support\FailureMessage;
use App\Support\VersionConflict;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ComfyWorkflow
{
    public const ID = 'background-flux2-klein-9b-v1';

    public const GRAPH_SHA = '3c1e593f316696b750c3f3a814452cd52ecb423946893002536e484ecf14263e';

    public function definition(): array
    {
        $raw = file_get_contents(config('studio.profiles_root').'/workflows/'.self::ID.'.json');
        if ($raw === false || ! hash_equals(self::GRAPH_SHA, hash('sha256', $raw))) {
            throw new \RuntimeException('Workflow definition differs from its pinned revision.');
        }

        $graph = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);

        return [
            'revision' => self::ID,
            'hash' => self::GRAPH_SHA,
            'graph' => $graph,
            'models' => [
                'runtime' => null,
                'checkpoint' => $graph['diffusion']['inputs']['unet_name'],
                'sha256' => '865ba09f5b4c3cbd3468a4bd3acb9fcb2f8740c54317482f0bcd4ed1d3655cee',
                'text_encoder' => $graph['encoder']['inputs']['clip_name'],
                'text_encoder_sha256' => 'abad16806e0cbabc54e0325d6565847443fe396d5f0be38bb3cd3fe75a1201d6',
                'vae' => $graph['vae']['inputs']['vae_name'],
                'vae_sha256' => 'd64f3a68e1cc4f9f4e29b6e0da38a0204fe9a49f2d4053f0ec1fa1ca02f9c4b5',
            ],
            'parameters' => [
                'steps' => $graph['schedule']['inputs']['steps'],
                'cfg' => 1,
                'sampler' => $graph['euler']['inputs']['sampler_name'],
                'scheduler' => $graph['schedule']['class_type'],
                'minimum_free_mib' => 5120,
            ],
        ];
    }

    public function settings(string $owner): array
    {
        $row = DB::table('comfy_settings')->where('owner_id', $owner)->first();

        return ['base_url' => $row->base_url ?? 'http://host.docker.internal:8188', 'version' => $row->version ?? 0, 'workflow' => self::ID];
    }

    public function save(string $owner, array $data): array
    {
        $url = rtrim($data['base_url'], '/');
        $parts = parse_url($url);
        // This deployment uses a host-local ComfyUI listener.
        abort_unless($parts && in_array($parts['scheme'] ?? '', ['http', 'https'], true) && in_array(strtolower($parts['host'] ?? ''), ['host.docker.internal', 'localhost', '127.0.0.1', '[::1]'], true) && ! array_diff(array_keys($parts), ['scheme', 'host', 'port']), 422);

        return DB::transaction(function () use ($owner, $url, $data) {
            Owner::lockForUpdate()->findOrFail($owner);
            $previous = $this->settings($owner);
            VersionConflict::check($previous['version'], $data['expected_version']);
            DB::table('comfy_settings')->updateOrInsert(['owner_id' => $owner], ['version' => $previous['version'] + 1, 'base_url' => $url, 'updated_at' => now(), 'created_at' => now()]);

            return $this->settings($owner);
        });
    }

    public function check(string $url): array
    {
        $def = $this->definition();
        $result = ['reachable' => false, 'ready' => false, 'runtime' => null, 'workflow' => $def['revision'], 'hash' => $def['hash'], 'model' => $def['models']['checkpoint'], 'problems' => []];
        $client = Http::baseUrl($url)->timeout(10)->connectTimeout(3)->withoutRedirecting();
        try {
            $stats = $client->get('/system_stats');
            $result['reachable'] = true;
            $runtime = $stats->json('system.comfyui_version');
            $result['runtime'] = is_string($runtime) ? $runtime : null;
            if (! $stats->successful() || ! is_array($stats->json('devices'))) {
                $result['problems'][] = 'COMFY_STATS_UNAVAILABLE';
            }
            foreach (array_unique(array_column($def['graph'], 'class_type')) as $type) {
                $info = $client->get('/object_info/'.$type);
                $required = $info->json($type.'.input.required');
                if (! $info->successful() || ! is_array($required)) {
                    $result['problems'][] = 'MISSING_NODE:'.$type;

                    continue;
                }
                foreach ($def['graph'] as $node) {
                    if ($node['class_type'] !== $type) {
                        continue;
                    }
                    if (array_diff(array_keys($required), array_keys($node['inputs']))) {
                        $result['problems'][] = 'NODE_CONTRACT:'.$type;
                    }
                    foreach (['unet_name', 'clip_name', 'vae_name', 'type', 'sampler_name'] as $field) {
                        if (! isset($node['inputs'][$field])) {
                            continue;
                        }
                        $input = $required[$field] ?? [];
                        $choices = $input[1]['options'] ?? $input[0] ?? [];
                        if (! is_array($choices) || ! in_array($node['inputs'][$field], $choices, true)) {
                            $result['problems'][] = 'UNAVAILABLE:'.$type.':'.$node['inputs'][$field];
                        }
                    }
                }
            }
        } catch (ConnectionException) {
            $result['problems'][] = 'CONNECTION_FAILED';
        }
        $result['ready'] = $result['reachable'] && $result['problems'] === [];
        $result['problem_messages'] = array_map($this->problemMessage(...), $result['problems']);

        return $result;
    }

    private function problemMessage(string $problem): string
    {
        [$code, $node, $value] = array_pad(explode(':', $problem, 3), 3, null);

        return match ($code) {
            'MISSING_NODE' => "В ComfyUI отсутствует узел «{$node}».",
            'NODE_CONTRACT' => "Входы узла «{$node}» несовместимы со схемой дорисовки.",
            'UNAVAILABLE' => "Узел «{$node}» не поддерживает значение «{$value}». Проверьте установленные модели и настройки узла.",
            'CONNECTION_FAILED' => FailureMessage::forCode('COMFY_CONNECTION_FAILED'),
            default => FailureMessage::forCode($code),
        };
    }
}
