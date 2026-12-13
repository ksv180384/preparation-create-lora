<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Jobs\Models\JobItem;
use App\Support\FailureMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class LmCircuit
{
    /** Called under the work queue gate. Only a model-list request can close an open circuit. */
    public function allowed(array $stages, CarbonImmutable $now): array
    {
        if (! array_filter($stages, fn ($stage) => str_starts_with($stage, 'lm_'))) {
            return $stages;
        }
        $state = DB::table('lm_circuit')->where('id', 1)->firstOrFail();
        if ($state->failures < 3) {
            return $stages;
        }
        $probe = ! $state->paused && CarbonImmutable::parse($state->until)->lte($now) && ! JobItem::where('stage', 'lm_check')->where('status', 'running')->exists();

        return array_filter($stages, fn ($stage) => ! str_starts_with($stage, 'lm_') || ($probe && $stage === 'lm_check'));
    }

    public function failed(JobItem $item, string $collection, CarbonImmutable $now, int $delay): void
    {
        $state = DB::table('lm_circuit')->where('id', 1);
        $failures = (int) $state->value('failures') + 1;
        if ($failures < 3) {
            $state->update(['failures' => $failures]);

            return;
        }
        $state->update([
            'failures' => $failures,
            'until' => $now->addSeconds(max(60, $delay)),
            'paused' => $failures > 3 && $item->stage === 'lm_check',
        ]);
        if ($failures === 3) {
            app(CreateJob::class)->execute($collection, [[
                'stage' => 'lm_check',
                'resource_class' => 'cpu',
                'inputs' => [
                    'settings_id' => $item->inputs['settings_id'],
                    'settings_version' => $item->inputs['settings_version'],
                    'breaker_probe' => true,
                ],
            ]]);
        }
    }

    public function success(string $stage): void
    {
        $query = DB::table('lm_circuit')->where('id', 1);
        if ($stage !== 'lm_check') {
            $query->where('failures', '<', 3);
        }
        $query->update(['failures' => 0, 'until' => null, 'paused' => false]);
    }

    public function uncertainGpu(string $owner): ?object
    {
        return DB::table('resource_leases as l')
            ->join('job_attempts as a', 'a.id', '=', 'l.attempt_id')
            ->join('job_items as i', 'i.id', '=', 'a.item_id')
            ->join('studio_jobs as j', 'j.id', '=', 'i.job_id')
            ->join('collections as c', 'c.id', '=', 'j.collection_id')
            ->where('c.owner_id', $owner)->where('l.state', 'uncertain')->where('l.resource_class', 'gpu')
            ->first(['a.id', 'a.created_at', 'a.status', 'a.failure_code', 'a.item_id', 'i.stage']);
    }

    public function gpuWaitMessage(string $owner, JobItem $item): ?string
    {
        if ($item->resource_class !== 'gpu' || ! in_array($item->status, ['queued', 'waiting_resource', 'retry_wait'], true)) {
            return null;
        }
        $slot = $this->uncertainGpu($owner);
        if (! $slot) {
            return null;
        }
        if (str_starts_with($slot->stage, 'comfy_')) {
            return 'Запрос в очереди. Сверьте состояние предыдущего запуска ComfyUI в панели дорисовки.';
        }
        if (str_starts_with($slot->stage, 'lm_')) {
            if (ReconcileLmGpu::supports($slot->stage, $slot->failure_code, $slot->status)) {
                return 'Студия проверяет, завершился ли предыдущий запрос LM Studio и свободна ли очередь ComfyUI. После проверки очередь продолжится автоматически.';
            }

            return 'Запрос в очереди. Проверьте в LM Studio, завершился ли предыдущий запрос. После его завершения освободите GPU в настройках студии.';
        }

        return 'Запрос в очереди. Проверьте, завершилось ли предыдущее задание на GPU, и подтвердите остановку в настройках студии.';
    }

    public function state(string $owner): array
    {
        $state = DB::table('lm_circuit')->where('id', 1)->firstOrFail();
        $slot = $this->uncertainGpu($owner);

        return [
            'until' => $state->until,
            'paused' => (bool) $state->paused,
            'uncertain' => $slot?->id,
            'auto_check' => $slot && ReconcileLmGpu::supports($slot->stage, $slot->failure_code, $slot->status),
            'reason' => $slot?->failure_code,
            'error_message' => FailureMessage::forCode($slot?->failure_code),
        ];
    }
}
