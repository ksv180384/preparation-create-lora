<?php

namespace App\Modules\Exports\Actions;

use App\Modules\Exports\Models\Export;
use App\Support\Storage\StudioStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class BuildExport
{
    public function __construct(private StudioStorage $storage) {}

    public function execute(string $id): void
    {
        DB::transaction(function () use ($id) {
            $export = Export::lockForUpdate()->findOrFail($id);
            if ($export->status !== 'pending') {
                return;
            }
            try {
                if ($export->format === 'zip') {
                    $source = Export::where('revision_id', $export->revision_id)->where('format', 'folder')->findOrFail($export->source_export_id);
                    if ($source->status !== 'ready') {
                        throw new RuntimeException($source->error_code ?? 'EXPORT_FAILED');
                    }
                    $path = $this->storage->path('exports', $source->relative_path);
                    if (! is_dir($path)) {
                        throw new RuntimeException('INVALID_MANIFEST');
                    }
                    $this->folder($source);
                    $bytes = app(BuildZip::class)->execute($export, $path);
                } else {
                    $bytes = $this->folder($export);
                }
                $export->forceFill([
                    'status' => 'ready',
                    'bytes' => $bytes,
                    'published_at' => now(),
                    'error_code' => null,
                ])->save();
            } catch (RuntimeException|\ErrorException $e) {
                $export->forceFill([
                    'status' => 'failed',
                    'error_code' => in_array($e->getMessage(), [
                        'DISK_FULL',
                        'NAME_COLLISION',
                        'INVALID_ARTIFACT',
                        'INVALID_MANIFEST',
                    ]) ? $e->getMessage() : 'EXPORT_FAILED',
                ])->save();
            }
        });
    }

    private function folder(Export $export): int
    {
        $revision = $export->revision()->firstOrFail();
        $snapshot = $revision->frozen_settings;
        $manifest = [
            'schema_version' => 1,
            'revision_id' => $revision->id,
            'revision_number' => $revision->revision_number,
            'snapshot_hash' => $revision->manifest_hash,
            'tools' => ['php' => PHP_VERSION, 'pipeline' => 'universal-v1'],
            'training_model' => null,
            'inference_model' => null,
            'trainer_commit' => null,
            ...$snapshot,
        ];
        $files = $snapshot['settings']['trainer_files'] ?? [];
        $profile = $snapshot['settings']['trainer_profile'] ?? null;
        if ($profile) {
            $manifest['training_model'] = $profile['training_checkpoint'];
            $manifest['inference_model'] = $profile['inference_checkpoint'];
            $manifest['trainer_commit'] = $profile['trainer']['version_or_commit'];
            $manifest['validation_evidence'] = $profile['validation_evidence'];
            unset($manifest['settings']['trainer_files']);
        }
        $manifestText = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
        $readme = "Универсальный набор изображений и подписей UTF-8.\nВерсия ".$revision->revision_number."\nПрофиль ".$snapshot['profile_id']."\n";
        if ($profile) {
            $readme .= 'AI Toolkit '.$manifest['trainer_commit']." · FLUX.2 Klein Base 4B.\nЗапустите python prepare-trainer.py <каталог-кеша> и присвойте напечатанный абсолютный путь переменной PCL_TRAIN_ROOT. Укажите PCL_KLEIN_BASE — локальный файл весов training_model.weights из ревизии training_model.revision в manifest.json. Используйте прямые слеши в путях. Запустите python run.py /полный/путь/train.yaml из каталога AI Toolkit. Кеши и выход обучения хранятся отдельно для каждой ревизии.\n";
        }
        if (collect($snapshot['items'])->contains(fn ($row) => isset($row['transform']['outpaint']))) {
            $readme .= "В набор включён сгенерированный фон. Для таких кадров transform.outpaint в manifest.json содержит источник, seed, версии графа и модели, проверку пикселей и ручное решение.\n";
        }
        $expected = [
            'manifest.json' => hash('sha256', $manifestText),
            'README.txt' => hash('sha256', $readme),
        ];
        foreach ($files as $name => $content) {
            if (! in_array($name, ['train.yaml', 'prepare-trainer.py'], true)) {
                throw new RuntimeException('INVALID_MANIFEST');
            }
            $expected[$name] = hash('sha256', $content);
        }
        $estimated = strlen($manifestText) + strlen($readme);
        foreach ($snapshot['items'] as $row) {
            $name = $row['export_basename'];
            if (! preg_match('/^[a-zA-Z0-9_-]+$/D', $name) || isset($expected[$name.'.png'])) {
                throw new RuntimeException('NAME_COLLISION');
            }
            $expected[$name.'.png'] = $row['sha256'];
            $expected[$name.'.txt'] = $row['caption_sha256'];
            $estimated += $row['bytes'] + strlen($row['caption']);
        }
        $final = $this->storage->path('exports', $export->relative_path);
        if (file_exists($final)) {
            return $this->verifyFolder($final, $expected);
        }
        $free = disk_free_space(dirname($final));
        if ($free === false || $free < $estimated + (int) config('studio.export_reserve_bytes', 1048576)) {
            throw new RuntimeException('DISK_FULL');
        }
        $staging = $this->storage->path('exports', 'staging-'.Str::uuid());
        if (! mkdir($staging, 0770)) {
            throw new RuntimeException('EXPORT_FAILED');
        }
        try {
            foreach ($snapshot['items'] as $row) {
                $key = DB::table('artifacts')->where('id', $row['artifact_id'])->value('storage_key');
                if (! $key) {
                    throw new RuntimeException('INVALID_ARTIFACT');
                }
                $source = $this->storage->path('artifacts', $key);
                $stem = $staging.'/'.$row['export_basename'];
                if (! is_file($source) || ! copy($source, $stem.'.png') || file_put_contents($stem.'.txt', $row['caption']) !== strlen($row['caption'])) {
                    throw new RuntimeException('INVALID_ARTIFACT');
                }
            }
            foreach ($files as $name => $content) {
                file_put_contents($staging.'/'.$name, $content);
            }
            file_put_contents($staging.'/manifest.json', $manifestText);
            file_put_contents($staging.'/README.txt', $readme);
            $size = $this->verifyFolder($staging, $expected);
            if (file_exists($final) || ! rename($staging, $final)) {
                throw new RuntimeException('NAME_COLLISION');
            }

            return $size;
        } finally {
            if (is_dir($staging)) {
                File::deleteDirectory($staging);
            }
        }
    }

    private function verifyFolder(string $dir, array $expected): int
    {
        if (! is_dir($dir) || count(scandir($dir) ?: []) !== count($expected) + 2) {
            throw new RuntimeException('NAME_COLLISION');
        }
        $total = 0;
        foreach ($expected as $name => $digest) {
            $path = $dir.'/'.$name;
            if (is_link($path) || ! is_file($path) || hash_file('sha256', $path) !== $digest) {
                throw new RuntimeException('INVALID_MANIFEST');
            }
            $total += filesize($path);
        }

        return $total;
    }
}
