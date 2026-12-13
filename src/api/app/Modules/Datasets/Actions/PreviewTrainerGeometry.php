<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Library\Models\ProtectionRevision;
use Illuminate\Support\Facades\DB;

class PreviewTrainerGeometry
{
    /** Match AI Toolkit get_bucket_for_image_size + BucketsMixin.setup_buckets. */
    public function geometry(int $w, int $h, ?array $protected = null): array
    {
        $pixels = min($w * $h, 512 ** 2);
        $scale = sqrt($pixels / ($w * $h));
        $rw = $w * $scale / 16;
        $rh = $h * $scale / 16;
        $best = null;
        $distance = PHP_INT_MAX;
        foreach ([floor($rw), ceil($rw)] as $a) {
            foreach ([floor($rh), ceil($rh)] as $b) {
                $bw = (int) $a * 16;
                $bh = (int) $b * 16;
                $area = $bw * $bh;
                $d = abs($area - $pixels);
                if ($area > 0 && $area <= 512 ** 2 && $d < $distance) {
                    $best = [$bw, $bh];
                    $distance = $d;
                }
            }
        }
        [$bw,$bh] = $best ?? [max(16, (int) floor($rw) * 16), max(16, (int) floor($rh) * 16)];
        $ratio = max($bw / $w, $bh / $h);
        $sw = (int) ceil($w * $ratio);
        $sh = (int) ceil($h * $ratio);
        $x = intdiv($sw - $bw, 2);
        $y = intdiv($sh - $bh, 2);
        $safe = ! $protected || ($x <= $protected[0] * $sw && $y <= $protected[1] * $sh && $x + $bw >= $protected[2] * $sw && $y + $bh >= $protected[3] * $sh);

        return ['source' => [$w, $h], 'resize' => [$sw, $sh], 'crop' => [$x, $y, $bw, $bh], 'protected' => $protected, 'protection_safe' => $safe, 'upscale' => $sw > $w || $sh > $h, 'identity' => $sw === $w && $sh === $h && $bw === $w && $bh === $h];
    }

    public function forItem(DraftItem $item): ?array
    {
        $artifact = $item->artifact_id ?? ($item->transform_spec ? null : DB::table('asset_outputs')->where(['asset_id' => $item->asset_id, 'stage' => 'normalize'])->value('artifact_id'));
        $size = DB::table('artifacts')->where('id', $artifact)->first(['width', 'height']);
        if (! $size) {
            return null;
        }
        $mask = $item->protection_revision_id ? ProtectionRevision::findOrFail($item->protection_revision_id) : null;
        $protected = null;
        if ($mask) {
            [$l,$t,$r,$b] = app(PlanGeometry::class)->protectedRect($mask);
            $spec = $item->transform_spec ?? [];
            [$cx,$cy,$cw,$ch] = $spec['crop'] ?? [0, 0, 1, 1];
            $w = $mask->normalized_width;
            $h = $mask->normalized_height;
            $left = round($cx * $w);
            $top = round($cy * $h);
            $width = max(1, round(($cx + $cw) * $w) - $left);
            $height = max(1, round(($cy + $ch) * $h) - $top);
            [$ox,$oy] = $spec['plan']['offset'] ?? [0, 0];
            [$rw,$rh] = $spec['plan']['retained'] ?? [$size->width, $size->height];
            $protected = [(($l - $left) * $rw / $width + $ox) / $size->width, (($t - $top) * $rh / $height + $oy) / $size->height, (($r - $left) * $rw / $width + $ox) / $size->width, (($b - $top) * $rh / $height + $oy) / $size->height];
        }

        return $this->geometry($size->width, $size->height, $protected) + ['artifact_id' => $artifact];
    }
}
