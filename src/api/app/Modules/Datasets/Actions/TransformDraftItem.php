<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\ProtectionRevision;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransformDraftItem
{
    public const PROFILE = 'universal-image-caption-v1';

    public function execute(string $owner, string $draft, string $id, array $data): DraftItem
    {
        return DB::transaction(function () use ($owner, $draft, $id, $data) {
            $item = DraftItem::where('draft_id', $draft)->whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->lockForUpdate()->findOrFail($id);
            VersionConflict::check($item->version, $data['expected_version']);
            $asset = ImageAsset::findOrFail($item->asset_id);
            $crop = isset($data['crop']) ? array_map('floatval', $data['crop']) : null;
            if ($crop && ($crop[2] <= 0 || $crop[3] <= 0 || $crop[0] + $crop[2] > 1.000000001 || $crop[1] + $crop[3] > 1.000000001)) {
                throw ValidationException::withMessages(['crop' => 'Прямоугольник должен находиться внутри кадра.']);
            }
            if ($crop && $asset->active_protection_id) {
                app(PlanGeometry::class)->checkCrop(ProtectionRevision::findOrFail($asset->active_protection_id), $crop);
            }
            $spec = [
                'crop' => $crop,
                'max_edge' => $data['max_edge'] ?? null,
                'coordinates' => 'exif-normalized',
                'interpolation' => 'lanczos',
                'alpha' => 'preserve',
                'color' => 'sRGB',
                'profile' => self::PROFILE,
                'revision' => '1',
                'protection_revision_id' => $asset->active_protection_id,
            ];
            if ($item->transform_spec == $spec) {
                return $item;
            }
            $item->protection_revision_id = $asset->active_protection_id;
            $item->transform_spec = $spec;
            $item->artifact_id = null;
            $item->qa_state = $asset->active_protection_id ? 'stale' : 'not_run';
            $item->version++;
            $item->save();
            $item->draft()->increment('version');
            app(CreateJob::class)->execute($item->collection_id, [[
                'stage' => 'transform',
                'resource_class' => 'cpu',
                'inputs' => [
                    'asset_id' => $asset->id,
                    'draft_item_id' => $item->id,
                    'source_sha256' => $asset->sourceFile()->firstOrFail()->sha256,
                    'transform' => $spec,
                ],
            ]]);

            return $item;
        });
    }
}
