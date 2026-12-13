<?php

namespace App\Support\Storage;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class StudioStorage
{
    /** Serialize the creation and final removal of content-addressed files across collections. */
    public function lockContent(string $sha256): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::selectOne('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$sha256]);
        }
    }

    /** Resolve only portable, relative keys below the designated storage area. */
    public function path(string $area, string $key): string
    {
        if (! in_array($area, ['originals', 'attempts', 'artifacts', 'staging', 'exports'], true)) {
            throw new InvalidArgumentException('Unknown storage area');
        }
        $parts = explode('/', $key);
        $path = config('studio.storage_root').'/'.$area;
        if (is_link($path)) {
            throw new InvalidArgumentException('Linked storage area');
        }
        foreach ($parts as $part) {
            if (! preg_match('/^[a-zA-Z0-9_-][a-zA-Z0-9_.-]{0,180}$/D', $part)) {
                throw new InvalidArgumentException('Invalid storage key');
            }
            $path .= '/'.$part;
            clearstatcache(true, $path);
            if (is_link($path)) {
                throw new InvalidArgumentException('Links are forbidden');
            }
        }

        return $path;
    }

    public function prepare(string $area, string $key): string
    {
        $path = $this->path($area, $key);
        $directory = dirname($path);
        if (! is_dir($directory) && ! @mkdir($directory, 0770, true) && ! is_dir($directory)) {
            throw new RuntimeException('Cannot create storage directory');
        }

        return $path;
    }

    public function removeFile(string $area, string $key): void
    {
        $path = $this->path($area, $key);
        if (is_file($path) && ! @unlink($path)) {
            clearstatcache(true, $path);
            if (is_file($path)) {
                throw new RuntimeException('Не удалось удалить файл из хранилища студии.');
            }
        }
    }
}
