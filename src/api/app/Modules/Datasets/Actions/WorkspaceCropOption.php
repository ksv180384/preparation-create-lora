<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\ProtectionRevision;

class WorkspaceCropOption
{
    public function __construct(private PlanGeometry $geometry) {}

    public function forAsset(ImageAsset $asset, ?ProtectionRevision $mask, ?string $normalized): ?array
    {
        $frame = $asset->frame_crop;
        if (! $frame || ! $normalized) {
            return null;
        }
        $option = ['frame' => $frame, 'normalized' => $normalized, 'key' => null, 'adjusted' => false, 'reason' => null];
        if (! $mask) {
            return ['reason' => 'MISSING_MASK'] + $option;
        }
        [$width, $height] = $frame['source'];
        if ([$mask->normalized_width, $mask->normalized_height] !== [$width, $height]) {
            return ['reason' => 'MASK_SIZE_CHANGED'] + $option;
        }
        if ($mask->reviewStateFor($asset) !== 'confirmed') {
            return ['reason' => 'CONFIRM_MASK'] + $option;
        }
        [$x, $y, $w, $h] = $frame['rect'];
        if ($x < 0 || $y < 0 || $x + $w > $width || $y + $h > $height) {
            return ['reason' => 'NEEDS_OUTPAINT'] + $option;
        }

        [$left, $top, $right, $bottom] = $this->geometry->protectedRect($mask);
        if ($right - $left > $w || $bottom - $top > $h) {
            return ['reason' => 'PROTECTED_CROP'] + $option;
        }
        // Keep the zoom and move only as far as the protected bounds require.
        $rect = [max($right - $w, min($x, $left)), max($bottom - $h, min($y, $top)), $w, $h];
        $plan = $this->geometry->options($mask, [$frame['target']], $rect)[1];
        if ($plan['kind'] !== 'crop_scale') {
            return ['reason' => $plan['reason'] ?? 'PROTECTED_CROP'] + $option;
        }
        $plan['key'] = hash('sha256', json_encode([$asset->id, $asset->frame_crop_version, $normalized, $plan], JSON_THROW_ON_ERROR));

        return ['frame' => [...$frame, 'rect' => $rect], 'adjusted' => $rect !== $frame['rect'], 'key' => $plan['key'], 'plan' => $plan] + $option;
    }
}
