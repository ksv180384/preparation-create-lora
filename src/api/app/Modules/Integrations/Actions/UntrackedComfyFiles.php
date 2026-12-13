<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Support\UserFacingHttpException;
use DirectoryIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UntrackedComfyFiles
{
    public function listing(): array
    {
        $entries = [];
        foreach (['input', 'output'] as $area) {
            $root = $this->root($area);
            if ($root === null) {
                continue;
            }
            foreach (new DirectoryIterator($root) as $entry) {
                $name = $entry->getFilename();
                if ($entry->isFile() && ! $entry->isLink() && $this->validName($area, $name)) {
                    $entries[strtolower(substr($name, 0, 36))][] = [$area, $name, $entry->getPathname()];
                }
            }
        }
        foreach (array_chunk(array_keys($entries), 500) as $ids) {
            foreach (GenerationRun::whereIn('id', $ids)->orWhereIn('external_id', $ids)->get(['id', 'external_id']) as $run) {
                unset($entries[$run->id], $entries[$run->external_id]);
            }
        }
        $files = [];
        foreach ($entries as $runId => $group) {
            foreach ($group as [$area, $name, $path]) {
                $size = @getimagesize($path);
                $token = $this->fingerprint($path);
                if (! $size || $size[2] !== IMAGETYPE_PNG || $token === null) {
                    continue;
                }
                $files[] = ['area' => $area, 'name' => $name, 'run_id' => $runId, 'width' => $size[0], 'height' => $size[1],
                    'bytes' => filesize($path), 'modified' => filemtime($path), 'revision' => $token];
            }
        }

        return $files;
    }

    public function path(string $area, string $name, string $revision): string
    {
        abort_unless($this->validName($area, $name), 404);
        $root = $this->root($area);
        abort_if($root === null, 404);
        $id = substr($name, 0, 36);
        throw_if(GenerationRun::whereKey($id)->orWhere('external_id', $id)->exists(), UserFacingHttpException::class, 409, 'Файл связан с запуском студии. Обновите список.');
        $path = $root.'/'.$name;
        $token = $this->fingerprint($path);
        abort_if($token === null, 404);
        throw_unless(hash_equals($token, $revision), UserFacingHttpException::class, 409, 'Файл изменился. Обновите список и просмотрите его снова.');
        $size = @getimagesize($path);
        abort_unless($size && $size[2] === IMAGETYPE_PNG, 404);

        return $path;
    }

    public function remove(string $area, string $name, string $revision): void
    {
        DB::transaction(function () use ($area, $name, $revision) {
            app(WorkQueue::class)->lock();
            $path = $this->path($area, $name, $revision);
            throw_unless(unlink($path), UserFacingHttpException::class, 500, 'Не удалось удалить PNG.');
        });
    }

    private function fingerprint(string $path): ?string
    {
        clearstatcache(true, $path);
        $entry = @lstat($path);
        if (! $entry || ($entry['mode'] & 0170000) !== 0100000) {
            return null;
        }
        $sha = @hash_file('sha256', $path);

        return $sha ? hash('sha256', implode(':', [$sha, $entry['ino'], $entry['mtime'], $entry['size']])) : null;
    }

    private function validName(string $area, string $name): bool
    {
        $id = substr($name, 0, 36);
        if (! Str::isUuid($id)) {
            return false;
        }
        $suffix = substr($name, 36);

        return match ($area) {
            'input' => $suffix === '.png',
            'output' => (bool) preg_match('/^_[0-9]{5,}_\.png$/D', $suffix),
            default => false,
        };
    }

    private function root(string $area): ?string
    {
        $root = config("studio.comfy_studio_$area");
        if (! $root) {
            return null;
        }
        throw_unless(is_dir($root) && ! is_link($root) && is_readable($root), UserFacingHttpException::class, 503, 'Каталог ComfyUI недоступен.');

        return $root;
    }
}
