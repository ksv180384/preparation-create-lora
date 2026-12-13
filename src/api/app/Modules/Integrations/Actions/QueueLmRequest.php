<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Jobs\Models\Job;
use App\Modules\Library\Models\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QueueLmRequest
{
    public function caption(string $owner, string $collection, array $data, array $inputs): Job
    {
        $policy = [
            'revision' => 'caption-v1',
            'language' => $data['language'],
            'goal' => $data['goal'],
            'trigger' => (string) ($data['trigger'] ?? ''),
            'detail' => $data['detail'],
            'format' => $data['format'] ?? 'sentence',
            'temperature' => 0.1,
            'max_tokens' => 2048,
            'reasoning' => 'off_when_supported',
        ];

        return $this->execute($owner, $collection, 'lm_caption', [...$inputs, 'policy' => $policy]);
    }

    public function execute(string $owner, string $collection, string $stage, array $inputs = []): Job
    {
        Collection::where('owner_id', $owner)->findOrFail($collection);
        $setting = DB::table('lm_settings')->where('owner_id', $owner)->latest('version')->first();
        if (! $setting) {
            throw ValidationException::withMessages(['model' => 'Выберите модель с поддержкой изображений в настройках LM Studio.']);
        }

        app(ConfigureLmStudio::class)->checkDestination($setting->base_url, $setting->confirmed_external_url);

        return app(CreateJob::class)->execute($collection, [[
            'stage' => $stage,
            'resource_class' => $stage === 'lm_check' ? 'cpu' : 'gpu',
            'inputs' => ['settings_id' => $setting->id, 'settings_version' => $setting->version, ...$inputs],
        ]]);
    }
}
