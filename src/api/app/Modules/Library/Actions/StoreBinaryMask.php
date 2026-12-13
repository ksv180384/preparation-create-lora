<?php

namespace App\Modules\Library\Actions;

use App\Support\Storage\StudioStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class StoreBinaryMask
{
    public function execute(string $file, int $w, int $h): array
    {
        $size = @getimagesize($file);
        if (! $size || $size[2] !== IMAGETYPE_PNG || $size[0] !== $w || $size[1] !== $h || $w * $h > 50000000) {
            throw ValidationException::withMessages(['mask' => 'Нужен PNG размера нормализованного изображения.']);
        }
        $im = @imagecreatefrompng($file);
        if (! $im) {
            throw ValidationException::withMessages(['mask' => 'Не удалось прочитать PNG.']);
        }
        $palette = [];
        for ($i = 0; $i < imagecolorstotal($im); $i++) {
            $c = imagecolorsforindex($im, $i);
            $palette[$i] = ($c['alpha'] << 24) | ($c['red'] << 16) | ($c['green'] << 8) | $c['blue'];
        }
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $pixel = imagecolorat($im, $x, $y);
                $rgb = $palette[$pixel] ?? $pixel;
                if ($rgb === 0) {
                    continue;
                }
                if ($rgb !== 0xFFFFFF) {
                    throw ValidationException::withMessages(['mask' => 'Маска должна состоять из непрозрачных белых и чёрных пикселей.']);
                }
                $minX = min($minX, $x);
                $maxX = max($maxX, $x);
                $minY = min($minY, $y);
                $maxY = max($maxY, $y);
            }
        }
        if ($maxX < 0) {
            throw ValidationException::withMessages(['mask' => 'Защитная область пуста.']);
        }
        $storage = app(StudioStorage::class);
        $temp = $storage->prepare('staging', 'protection/'.Str::uuid().'.png');
        try {
            if (! imagepng($im, $temp)) {
                throw new RuntimeException('Cannot encode mask');
            }
            $sha = hash_file('sha256', $temp);
            $storage->lockContent($sha);
            $key = 'protection/'.substr($sha, 0, 2).'/'.$sha.'.png';
            $final = $storage->prepare('artifacts', $key);
            if (! is_file($final) && ! @link($temp, $final) && ! is_file($final)) {
                throw new RuntimeException('Cannot publish mask');
            }
            if (! hash_equals($sha, hash_file('sha256', $final))) {
                throw new RuntimeException('Damaged mask artifact');
            }
            DB::table('mask_artifacts')->insertOrIgnore(['id' => (string) Str::uuid(), 'sha256' => $sha, 'storage_key' => $key, 'bytes' => filesize($final), 'created_at' => now()]);

            return [DB::table('mask_artifacts')->where('sha256', $sha)->value('id'), [$minX / $w, $minY / $h, ($maxX + 1) / $w, ($maxY + 1) / $h]];
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
