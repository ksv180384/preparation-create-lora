<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Integrations\Models\GenerationRun;
use App\Support\Storage\StudioStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CleanComfySceneFiles
{
    private const PUBLISHED = ['candidate_ready', 'accepted', 'rejected'];

    public const TERMINAL = [...self::PUBLISHED, 'discarded', 'cancelled', 'failed'];

    public function execute(GenerationRun $run): void
    {
        if (! Str::isUuid($run->id) || ! in_array($run->state, self::TERMINAL, true)
            || (! $run->scene_asset_id && $run->external_id === null)
            || ($run->external_id !== null && $run->external_id !== $run->id)) {
            return;
        }
        $files = [];
        foreach (['input', 'output'] as $area) {
            $dir = config("studio.comfy_studio_$area");
            if (! $dir) {
                continue;
            }
            if (! is_dir($dir) || is_link($dir) || ! is_readable($dir)) {
                throw new RuntimeException('Каталог студии ComfyUI недоступен.');
            }
            // ComfyUI SaveImage numbers files under the unique studio/<run UUID> prefix.
            $paths = $area === 'input' ? [$dir.'/'.$run->id.'.png'] : glob($dir.'/'.$run->id.'_[0-9]*_.png', GLOB_NOSORT);
            if ($paths === false) {
                throw new RuntimeException('Не удалось прочитать список PNG ComfyUI.');
            }
            foreach ($paths as $path) {
                if ($area === 'output' && ! preg_match('/^'.preg_quote($run->id, '/').'_[0-9]{5,}_\.png$/D', basename($path))) {
                    continue;
                }
                if (! is_link($path) && is_file($path)) {
                    $files[] = $path;
                }
            }
        }
        if ($files && in_array($run->state, self::PUBLISHED, true)) {
            $published = DB::table('studio_artifacts')->where('id', $run->artifact_id)->first();
            if (! $published) {
                return;
            }
            $local = app(StudioStorage::class)->path('artifacts', $published->storage_key);
            if (! is_file($local) || ! hash_equals($published->sha256, (string) @hash_file('sha256', $local))) {
                return;
            }
        }
        foreach ($files as $path) {
            if (! @unlink($path)) {
                clearstatcache(true, $path);
                if (is_file($path)) {
                    throw new RuntimeException('Не удалось удалить служебный PNG ComfyUI.');
                }
            }
        }
    }
}
