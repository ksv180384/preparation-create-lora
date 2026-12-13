<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\JobItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class ReconcileLmGpu
{
    public static function supports(string $stage, ?string $failure, ?string $status = null): bool
    {
        return in_array($stage, ['lm_caption', 'lm_vision'], true)
            && ($status === 'cancelled' || in_array($failure, ['LEASE_EXPIRED', 'UNKNOWN_INFERENCE', 'READ_TIMEOUT'], true));
    }

    public function probe(): ?array
    {
        $owner = config('studio.owner_id');
        $slot = app(LmCircuit::class)->uncertainGpu($owner);
        if (! $slot || ! self::supports($slot->stage, $slot->failure_code, $slot->status)) {
            return null;
        }
        $inputs = JobItem::findOrFail($slot->item_id)->inputs;
        $settings = DB::table('lm_settings')->where('id', $inputs['settings_id'])->where('owner_id', $owner)->firstOrFail();
        app(ConfigureLmStudio::class)->checkDestination($settings->base_url, $settings->confirmed_external_url);
        $comfy = app(ComfyWorkflow::class)->settings($owner);

        return [
            'attempt_id' => $slot->id,
            'started_ms' => CarbonImmutable::parse($slot->created_at)->getTimestampMs(),
            'base_url' => $settings->base_url,
            'native_url' => $settings->native_url,
            'model' => $settings->model,
            'token' => $settings->secret ? Crypt::decryptString($settings->secret) : null,
            'comfy_url' => $comfy['base_url'],
            'comfy_configured' => $comfy['version'] > 0,
            'issued_at' => now()->timestamp,
        ];
    }

    public function release(string $attempt, array $evidence): void
    {
        DB::transaction(function () use ($attempt, $evidence) {
            $now = app(WorkQueue::class)->lock();
            $probe = $this->probe();
            if (! $probe || $probe['attempt_id'] !== $attempt) {
                return;
            }
            abort_unless($probe['model'] === $evidence['model'] && $probe['comfy_url'] === $evidence['comfy_url']
                && ($evidence['comfy_status'] === 'empty' || ! $probe['comfy_configured'])
                && $evidence['last_used_ms'] >= $probe['started_ms'] && $evidence['last_used_ms'] <= $now->getTimestampMs()
                && $evidence['issued_at'] >= $now->timestamp - 20 && $evidence['issued_at'] <= $now->timestamp, 409);

            DB::table('resource_leases')->where('resource_class', 'gpu')->where('attempt_id', $attempt)
                ->where('state', 'uncertain')->update(['state' => 'free', 'attempt_id' => null]);
        });
    }
}
