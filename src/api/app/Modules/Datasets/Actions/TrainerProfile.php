<?php

namespace App\Modules\Datasets\Actions;

use RuntimeException;

class TrainerProfile
{
    public const KLEIN = 'flux2-klein-4b';

    public function catalog(): array
    {
        $root = config('studio.profiles_root');
        $result = [];
        foreach ($this->entries() as $entry) {
            $id = $entry['profile_id'];
            $profile = isset($entry['file']) ? json_decode(file_get_contents($root.'/'.$entry['file']), true, flags: JSON_THROW_ON_ERROR) : [];
            $family = $id === self::KLEIN ? 'FLUX.2 Klein 4B' : ($profile['family'] ?? 'Универсальный');
            $result[] = ['id' => $id, 'family' => $family, 'revision' => $entry['revision'] ?? '1', 'status' => $entry['status'], 'selectable' => $entry['status'] !== 'unsupported',
                'resolutions' => $profile['resolutions'] ?? [], 'dimension_multiple' => $profile['dimension_multiple'] ?? null, 'limits' => $profile['limitations'] ?? 'Размеры задаёт пользователь.',
                'training' => $profile['training_checkpoint']['repo'] ?? null, 'inference' => $profile['inference_checkpoint']['repo'] ?? null];
        }

        return $result;
    }

    public function selectableIds(): array
    {
        return array_column(array_filter($this->entries(), fn (array $entry) => $entry['status'] !== 'unsupported'), 'profile_id');
    }

    public function freeze(string $id = self::KLEIN): array
    {
        if ($id === TransformDraftItem::PROFILE) {
            return [];
        }
        $entry = collect($this->entries())->firstWhere('profile_id', $id);
        if (! isset($entry['file'])) {
            throw new RuntimeException('TRAINER_PROFILE_UNAVAILABLE');
        }
        $root = config('studio.profiles_root');
        $read = static function (string $name) use ($root): string {
            $value = file_get_contents($root.'/'.$name);
            if ($value === false) {
                throw new RuntimeException('TRAINER_PROFILE_UNAVAILABLE');
            }

            return $value;
        };
        $profile = json_decode($read($entry['file']), true, flags: JSON_THROW_ON_ERROR);
        if ($id !== self::KLEIN) {
            return ['preparation_profile' => $profile];
        }
        $template = $profile['config_template_revision'];
        $directory = dirname($entry['file']);

        return [
            'trainer_profile' => $profile,
            'trainer_files' => [
                'train.yaml' => $read("$directory/train-$template.yaml"),
                'prepare-trainer.py' => $read("$directory/prepare-$template.py"),
            ],
        ];
    }

    private function entries(): array
    {
        $path = config('studio.profiles_root').'/registry.json';

        return json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR)['profiles'];
    }
}
