<?php

namespace App\Modules\Library\Actions;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveFrameCrop
{
    public function execute(string $owner, string $id, array $data): array
    {
        return DB::transaction(function () use ($owner, $id, $data) {
            $asset = ImageAsset::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))
                ->lockForUpdate()->findOrFail($id);
            $source = DB::table('asset_outputs as o')->join('artifacts as a', 'a.id', '=', 'o.artifact_id')
                ->where('o.asset_id', $id)->where('o.stage', 'normalize')->first(['a.width', 'a.height']);
            [$x, $y, $width, $height] = $rect = array_map('intval', $data['rect']);
            [$tw, $th] = $target = array_map('intval', $data['target']);
            if (! $source || $width < $tw || $height < $th || $width * $th !== $height * $tw
                || $x >= $source->width || $y >= $source->height || $x + $width <= 0 || $y + $height <= 0) {
                throw ValidationException::withMessages(['rect' => 'Рамка должна захватывать часть исходника и сохранять пропорции результата без увеличения.']);
            }
            $crop = ['source' => [$source->width, $source->height], 'target' => $target, 'rect' => $rect];
            if ($asset->frame_crop != $crop) {
                VersionConflict::check($asset->frame_crop_version, $data['expected_version']);
                $asset->frame_crop = $crop;
                $asset->frame_crop_version++;
                $asset->save();
            }

            return ['crop' => $crop, 'version' => $asset->frame_crop_version];
        }, 3);
    }
}
