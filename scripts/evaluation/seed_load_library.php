<?php

use App\Support\Storage\StudioStorage;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== 'pcl_076_evaluation' || DB::table('collections')->exists()) {
    throw new RuntimeException('Use an empty pcl_076_evaluation database and a dedicated storage volume.');
}

function fixturePng(int $index, int $width, int $height, string $path): array
{
    $image = imagecreatetruecolor($width, $height);
    $background = imagecolorallocate($image, ($index * 97) % 256, ($index * 71) % 256, $index % 256);
    imagefill($image, 0, 0, $background);
    imagestring($image, 5, 12, 12, 'Frame '.$index, 0xFFFFFF);
    $target = fopen($path, 'xb');
    if ($target === false) {
        throw new RuntimeException('Fixture file already exists or is inaccessible.');
    }
    try {
        if (! imagepng($image, $target, 1)) {
            throw new RuntimeException('Cannot write fixture PNG.');
        }
    } finally {
        fclose($target);
    }

    return [hash_file('sha256', $path), filesize($path)];
}

$store = app(StudioStorage::class);
$owner = config('studio.owner_id');
$now = now();
$collections = [];
for ($group = 0; $group < 10; $group++) {
    $collection = (string) Str::uuid();
    $job = (string) Str::uuid();
    DB::transaction(function () use ($group, $collection, $job, $now, $owner, $store) {
        DB::table('collections')->insert([
            'id' => $collection, 'owner_id' => $owner, 'name' => sprintf('Load %02d', $group + 1),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('studio_jobs')->insert([
            'id' => $job, 'collection_id' => $collection, 'status' => 'completed',
            'total_items' => 500, 'created_at' => $now, 'updated_at' => $now,
        ]);

        for ($offset = 0; $offset < 500; $offset += 50) {
            $rows = [];
            for ($n = $offset; $n < $offset + 50; $n++) {
                $index = 500 * $group + $n;
                $source = (string) Str::uuid();
                $asset = (string) Str::uuid();
                $item = (string) Str::uuid();
                $attempt = (string) Str::uuid();
                $artifact = (string) Str::uuid();
                $file = sprintf('frame-%04d.png', $index);
                $key = 'load/'.$file;
                [$originalHash, $originalBytes] = fixturePng($index, 640, 480, $store->prepare('originals', $key));
                [$thumbHash, $thumbBytes] = fixturePng($index, 256, 192, $store->prepare('artifacts', $key));
                $rows['source_files'][] = [
                    'id' => $source, 'sha256' => $originalHash, 'storage_key' => 'originals/'.$key,
                    'byte_size' => $originalBytes, 'mime' => 'image/png', 'width' => 640, 'height' => 480,
                ];
                $rows['image_assets'][] = [
                    'id' => $asset, 'collection_id' => $collection, 'source_file_id' => $source,
                    'original_name' => $file, 'relative_import_path' => $file, 'created_at' => $now,
                ];
                $rows['job_items'][] = [
                    'id' => $item, 'job_id' => $job, 'stage' => 'thumbnail', 'resource_class' => 'cpu',
                    'status' => 'succeeded', 'inputs' => '{}', 'input_fingerprint' => $originalHash, 'sequence' => $n,
                ];
                $rows['job_attempts'][] = [
                    'id' => $attempt, 'item_id' => $item, 'number' => 1, 'worker_id' => 'load-fixture',
                    'token_hash' => $originalHash, 'status' => 'succeeded', 'lease_expires_at' => $now,
                ];
                $rows['complete_receipts'][] = [
                    'id' => $artifact, 'attempt_id' => $attempt, 'request_key' => $item, 'request_hash' => $thumbHash,
                    'input_fingerprint' => $originalHash, 'filename' => $file, 'sha256' => $thumbHash, 'bytes' => $thumbBytes,
                ];
                $rows['studio_artifacts'][] = [
                    'id' => $artifact, 'receipt_id' => $artifact, 'collection_id' => $collection, 'storage_key' => $key,
                    'sha256' => $thumbHash, 'bytes' => $thumbBytes, 'mime' => 'image/png',
                ];
                $rows['asset_outputs'][] = [
                    'asset_id' => $asset, 'stage' => 'thumbnail', 'item_id' => $item, 'artifact_id' => $artifact,
                ];
            }
            foreach ($rows as $table => $records) {
                DB::table($table)->insert($records);
            }
        }
    });
    $collections[] = $collection;
}
echo json_encode($collections, JSON_THROW_ON_ERROR).PHP_EOL;
