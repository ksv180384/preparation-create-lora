<?php

namespace App\Modules\Exports\Actions;

use App\Modules\Exports\Models\Export;
use App\Support\Storage\StudioStorage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class BuildZip
{
    public function execute(Export $export, string $folder): int
    {
        $path = app(StudioStorage::class)->path('exports', $export->relative_path);
        $files = array_values(array_diff(scandir($folder) ?: [], ['.', '..']));
        if (is_file($path)) {
            $this->verify($path, $folder, $files);

            return (int) filesize($path);
        }
        $required = array_sum(array_map(fn ($name) => filesize($folder.'/'.$name), $files));
        if (disk_free_space(dirname($path)) < $required + (int) config('studio.export_reserve_bytes', 1048576)) {
            throw new RuntimeException('DISK_FULL');
        }
        $staging = dirname($path).'/zip-'.Str::uuid().'.part';
        try {
            $archive = new ZipArchive;
            if ($archive->open($staging, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException('EXPORT_FAILED');
            }
            try {
                foreach ($files as $name) {
                    if (! $archive->addFile($folder.'/'.$name, $name)) {
                        throw new RuntimeException('EXPORT_FAILED');
                    }
                }
            } finally {
                if (! $archive->close()) {
                    throw new RuntimeException('EXPORT_FAILED');
                }
            }
            $this->verify($staging, $folder, $files);
            if (file_exists($path) || ! rename($staging, $path)) {
                throw new RuntimeException('NAME_COLLISION');
            }

            return (int) filesize($path);
        } finally {
            if (is_file($staging)) {
                unlink($staging);
            }
        }
    }

    private function verify(string $zip, string $folder, array $files): void
    {
        $archive = new ZipArchive;
        if ($archive->open($zip, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('INVALID_MANIFEST');
        }
        try {
            if ($archive->numFiles !== count($files)) {
                throw new RuntimeException('INVALID_MANIFEST');
            }
            foreach ($files as $name) {
                $stream = $archive->getStream($name);
                if (! $stream) {
                    throw new RuntimeException('INVALID_MANIFEST');
                }
                $hash = hash_init('sha256');
                try {
                    hash_update_stream($hash, $stream);
                } finally {
                    fclose($stream);
                }
                if (hash_final($hash) !== hash_file('sha256', $folder.'/'.$name)) {
                    throw new RuntimeException('INVALID_MANIFEST');
                }
            }
        } finally {
            $archive->close();
        }
    }
}
