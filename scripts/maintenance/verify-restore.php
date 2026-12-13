<?php

use App\Modules\Datasets\Models\DatasetRevision;
use App\Modules\Exports\Models\Export;
use App\Support\Storage\StudioStorage;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

set_exception_handler(static function (Throwable $error): never {
    $message = str_starts_with($error->getMessage(), 'Recovery validation failed:') ? $error->getMessage() : 'Recovery validation failed: unreadable data or key';
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
});

function verifyRecovery(bool $valid, string $kind): void
{
    if (! $valid) {
        throw new RuntimeException("Recovery validation failed: {$kind}");
    }
}

$storage = app(StudioStorage::class);
$counts = ['revisions' => 0, 'artifacts' => 0, 'exports' => 0, 'credentials' => 0, 'private_responses' => 0];
$sample = [];
foreach (DatasetRevision::whereNotNull('published_at')->cursor() as $revision) {
    $counts['revisions']++;
    $sample['collection'] = $revision->collection_id;
    foreach ($revision->frozen_settings['items'] as $row) {
        $key = DB::table('artifacts')->where('id', $row['artifact_id'])->value('storage_key');
        verifyRecovery(is_string($key), 'artifact record');
        $file = $storage->path('artifacts', $key);
        verifyRecovery(is_file($file) && hash_file('sha256', $file) === $row['sha256'], 'published artifact');
        verifyRecovery(hash('sha256', $row['caption']) === $row['caption_sha256'], 'frozen caption');
        $counts['artifacts']++;
    }
}

foreach (Export::where('status', 'ready')->with('revision')->cursor() as $export) {
    $zip = null;
    $root = $storage->path('exports', $export->relative_path);
    if ($export->format === 'zip') {
        $zip = new ZipArchive;
        verifyRecovery($zip->open($root, ZipArchive::RDONLY) === true, 'open ZIP');
        $sample['download'] = $export->id;
        $sample['download_sha256'] = hash_file('sha256', $root);
    } else {
        verifyRecovery($export->format === 'folder' && is_dir($root), 'export folder');
    }
    try {
        $raw = $zip ? $zip->getFromName('manifest.json') : file_get_contents($root.'/manifest.json');
        $manifest = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        $revision = $export->revision;
        verifyRecovery($manifest['revision_id'] === $revision->id && $manifest['snapshot_hash'] === $revision->manifest_hash && $manifest['items'] === $revision->frozen_settings['items'], 'export provenance');
        foreach ($manifest['items'] as $row) {
            $stem = $row['export_basename'];
            verifyRecovery(preg_match('/^[a-zA-Z0-9_-]+$/D', $stem) === 1, 'export basename');
            foreach (['.png' => 'sha256', '.txt' => 'caption_sha256'] as $suffix => $key) {
                $name = $stem.$suffix;
                $stream = $zip ? $zip->getStream($name) : fopen($root.'/'.$name, 'rb');
                verifyRecovery(is_resource($stream), 'export file');
                try {
                    $hash = hash_init('sha256');
                    hash_update_stream($hash, $stream);
                    verifyRecovery(hash_final($hash) === $row[$key], 'export file digest');
                } finally {
                    fclose($stream);
                }
            }
        }
        $counts['exports']++;
    } finally {
        $zip?->close();
    }
}

foreach ([['lm_settings', 'secret', 'credentials'], ['lm_results', 'private_response', 'private_responses']] as [$table, $column, $counter]) {
    foreach (DB::table($table)->select($column)->whereNotNull($column)->cursor() as $record) {
        Crypt::decryptString($record->$column);
        $counts[$counter]++;
    }
}

echo json_encode(['counts' => $counts, 'sample' => $sample], JSON_THROW_ON_ERROR).PHP_EOL;
