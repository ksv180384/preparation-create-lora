<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Library\Models\ProtectionRevision;
use Illuminate\Validation\ValidationException;

class PlanGeometry
{
    /** Half-open pixel bounds in the EXIF-normalized original. */
    public function protectedRect(ProtectionRevision $mask): array
    {
        $w = $mask->normalized_width;
        $h = $mask->normalized_height;
        [$l, $t, $r, $b] = $mask->bounds;
        $pad = (int) ceil($mask->margin * min($w, $h));

        return [max(0, (int) round($l * $w) - $pad), max(0, (int) round($t * $h) - $pad), min($w, (int) round($r * $w) + $pad), min($h, (int) round($b * $h) + $pad)];
    }

    public function checkCrop(ProtectionRevision $mask, array $crop): void
    {
        [$x,$y,$cw,$ch] = $crop;
        $w = $mask->normalized_width;
        $h = $mask->normalized_height;
        [$l,$t,$r,$b] = $this->protectedRect($mask);
        if (round($x * $w) > $l || round($y * $h) > $t || round(($x + $cw) * $w) < $r || round(($y + $ch) * $h) < $b) {
            throw ValidationException::withMessages(['crop' => 'Кадрирование отсекает защитную область или её запас.']);
        }
    }

    /** @param array{int, int, int, int} $crop Pixel rectangle in the normalized source. */
    public function positionCrop(array $plan, array $crop): array
    {
        if ($plan['kind'] !== 'crop_scale') {
            throw ValidationException::withMessages(['crop_px' => 'Рамку можно перемещать в варианте с кадрированием.']);
        }

        [$x, $y, $width, $height] = $crop;
        [$sw, $sh] = $plan['source'];
        [$tw, $th] = $plan['canvas'];
        if ($x < 0 || $y < 0 || $width < $tw || $height < $th || $x > $sw - $width || $y > $sh - $height || $width * $th !== $height * $tw) {
            throw ValidationException::withMessages(['crop_px' => 'Рамка должна помещаться в исходнике и соответствовать выбранным пропорциям и разрешению.']);
        }
        [$left, $top, $right, $bottom] = $plan['protected'];
        if ($x > $left || $y > $top || $x + $width < $right || $y + $height < $bottom) {
            throw ValidationException::withMessages(['crop_px' => 'Рамка отсекает защитную область или её запас.']);
        }
        if ($crop !== $plan['crop_px']) {
            $plan['key'] = hash('sha256', json_encode([$plan['key'], $crop], JSON_THROW_ON_ERROR));
            $plan['crop_px'] = $crop;
            $plan['scale'] = $tw / $width;
        }

        return $plan;
    }

    public function options(ProtectionRevision $mask, array $targets, ?array $frame = null): array
    {
        $w = (int) $mask->normalized_width;
        $h = (int) $mask->normalized_height;
        [$l,$t,$r,$b] = $this->protectedRect($mask);
        $directions = ['left' => $l > 0, 'right' => $r < $w, 'top' => $t > 0, 'bottom' => $b < $h];
        $base = ['source' => [$w, $h], 'protected' => [$l, $t, $r, $b], 'allowed_directions' => $directions, 'protection_revision_id' => $mask->id];
        $options = [$base + ['kind' => 'original', 'canvas' => [$w, $h], 'crop_px' => [0, 0, $w, $h], 'scale' => 1, 'retained' => [$w, $h], 'offset' => [0, 0], 'generated_area_ratio' => 0]];
        if ($frame !== null) {
            $options[] = $this->frameOption($base, array_map('intval', $targets[0]), $frame);

            return $options;
        }
        foreach ($targets as [$tw,$th]) {
            $g = $tw;
            $d = $th;
            while ($d) {
                [$g,$d] = [$d, $g % $d];
            }
            $unitW = intdiv($tw, $g);
            $unitH = intdiv($th, $g);
            $n = min(intdiv($w, $unitW), intdiv($h, $unitH));
            $cw = $n * $unitW;
            $ch = $n * $unitH;
            $target = $base + ['canvas' => [$tw, $th]];
            if ($cw >= max($tw, $r - $l) && $ch >= max($th, $b - $t)) {
                $x = max(0, $r - $cw, min($l, intdiv($w - $cw, 2)));
                $y = max(0, $b - $ch, min($t, intdiv($h - $ch, 2)));
                $options[] = $target + ['kind' => 'crop_scale', 'crop_px' => [$x, $y, $cw, $ch], 'scale' => $tw / $cw, 'retained' => [$tw, $th], 'offset' => [0, 0], 'generated_area_ratio' => 0];

                continue;
            }
            $scale = min(1, $tw / $w, $th / $h);
            $rw = max(1, (int) round($w * $scale));
            $rh = max(1, (int) round($h * $scale));
            $dx = $tw - $rw;
            $dy = $th - $rh;
            if (($dx && ! $directions['left'] && ! $directions['right']) || ($dy && ! $directions['top'] && ! $directions['bottom'])) {
                $options[] = $target + ['kind' => 'blocked', 'reason' => 'PROTECTED_EDGE'];

                continue;
            }
            $x = $directions['left'] ? ($directions['right'] ? intdiv($dx, 2) : $dx) : 0;
            $y = $directions['top'] ? ($directions['bottom'] ? intdiv($dy, 2) : $dy) : 0;
            $options[] = $target + ['kind' => 'canvas', 'crop_px' => [0, 0, $w, $h], 'scale' => $scale, 'retained' => [$rw, $rh], 'offset' => [$x, $y], 'generated_area_ratio' => 1 - $rw * $rh / ($tw * $th)];
        }

        return $options;
    }

    /** frame_rect is the requested canvas in source pixels; crop_px is its intersection with the source. */
    private function frameOption(array $base, array $canvas, array $frame): array
    {
        [$x, $y, $width, $height] = $frame;
        [$tw, $th] = $canvas;
        [$sw, $sh] = $base['source'];
        $left = max(0, $x);
        $top = max(0, $y);
        $right = min($sw, $x + $width);
        $bottom = min($sh, $y + $height);
        if ($width < $tw || $height < $th || $width * $th !== $height * $tw || $left >= $right || $top >= $bottom) {
            throw ValidationException::withMessages(['frame_rect' => 'Рамка должна пересекать исходник и соответствовать пропорциям и разрешению результата.']);
        }
        $plan = $base + ['frame_rect' => $frame, 'canvas' => $canvas];
        [$pl, $pt, $pr, $pb] = $base['protected'];
        if ($left > $pl || $top > $pt || $right < $pr || $bottom < $pb) {
            return $plan + ['kind' => 'blocked', 'reason' => 'PROTECTED_CROP'];
        }
        $allowed = $base['allowed_directions'];
        if (($x < 0 && ! $allowed['left']) || ($y < 0 && ! $allowed['top'])
            || ($right < $x + $width && ! $allowed['right']) || ($bottom < $y + $height && ! $allowed['bottom'])) {
            return $plan + ['kind' => 'blocked', 'reason' => 'PROTECTED_EDGE'];
        }
        $crop = [$left, $top, $right - $left, $bottom - $top];
        $scale = $tw / $width;
        $rw = (int) round($crop[2] * $scale);
        $rh = (int) round($crop[3] * $scale);
        if (! $rw || ! $rh || ($crop !== $frame && $rw === $tw && $rh === $th)) {
            return $plan + ['kind' => 'blocked', 'reason' => 'SUBPIXEL_AREA'];
        }
        $ox = min($tw - $rw, (int) round(($left - $x) * $scale));
        $oy = min($th - $rh, (int) round(($top - $y) * $scale));

        return $plan + [
            'kind' => $crop === $frame ? 'crop_scale' : 'canvas',
            'crop_px' => $crop,
            'scale' => $scale,
            'retained' => [$rw, $rh],
            'offset' => [$ox, $oy],
            'generated_area_ratio' => 1 - $rw * $rh / ($tw * $th),
        ];
    }
}
