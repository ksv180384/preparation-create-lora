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

class PrepareGeometryPlan
{
    public function execute(string $owner, string $draft, string $id, array $data, bool $apply): array
    {
        return DB::transaction(function () use ($owner, $draft, $id, $data, $apply) {
            $item = DraftItem::where('draft_id', $draft)->whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->lockForUpdate()->findOrFail($id);
            VersionConflict::check($item->version, $data['expected_version']);
            $asset = ImageAsset::findOrFail($item->asset_id);
            $options = $this->options($asset, $item->id, $item->version, $data);
            if (! $apply) {
                return $options;
            }

            return $this->applyPlan($asset, $item, $this->confirmedOption($options, $data));
        }, 3);
    }

    /** Previewing from the gallery must not create a draft. */
    public function forNewDraft(string $owner, string $id, array $data, bool $apply): array
    {
        return DB::transaction(function () use ($owner, $id, $data, $apply) {
            $asset = ImageAsset::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->lockForUpdate()->findOrFail($id);
            VersionConflict::check($asset->version, $data['expected_version']);
            $options = $this->options($asset, $id, $asset->version, $data);
            if (! $apply) {
                return $options;
            }
            $choice = $this->confirmedOption($options, $data);
            $draft = app(BuildManualDraft::class)->create($owner, $asset->collection_id, mb_substr('Кадр · '.$asset->original_name, 0, 255), [$id], $data['profile_id'] ?? TransformDraftItem::PROFILE);
            $item = $draft->items()->sole();

            return $this->applyPlan($asset, $item, $choice) + ['draft_id' => $draft->id, 'item_id' => $item->id];
        }, 3);
    }

    private function options(ImageAsset $asset, string $id, int $version, array $data): array
    {
        $mask = ProtectionRevision::find($asset->active_protection_id);
        if (! $mask) {
            throw ValidationException::withMessages(['protection' => 'Сначала сохраните защитную маску кадра.']);
        }
        $options = app(PlanGeometry::class)->options($mask, $data['targets'], isset($data['frame_rect']) ? array_map('intval', $data['frame_rect']) : null);
        foreach ($options as &$option) {
            $option['key'] = hash('sha256', json_encode([$id, $version, $option], JSON_THROW_ON_ERROR));
        }

        return ['options' => $options, 'review_state' => $mask->reviewStateFor($asset)];
    }

    private function confirmedOption(array $options, array $data): array
    {
        $choice = collect($options['options'])->firstWhere('key', $data['key']);
        if (! $choice || $choice['kind'] === 'blocked' || $options['review_state'] !== 'confirmed') {
            throw ValidationException::withMessages(['plan' => 'Требуются актуальный разрешённый план и проверенная маска.']);
        }

        if (isset($data['crop_px'])) {
            return app(PlanGeometry::class)->positionCrop($choice, array_map('intval', $data['crop_px']));
        }

        return $choice;
    }

    public function applyPlan(ImageAsset $asset, DraftItem $item, array $choice): array
    {
        [$x,$y,$w,$h] = $choice['crop_px'];
        [$sw,$sh] = $choice['source'];
        $spec = ['profile' => $item->draft->profile_id, 'revision' => $item->draft->profile_revision, 'coordinates' => 'exif-normalized', 'crop' => [$x / $sw, $y / $sh, $w / $sw, $h / $sh], 'max_edge' => max($choice['retained']), 'protection_revision_id' => $choice['protection_revision_id'], 'plan' => $choice, 'confirmed' => true];
        $item->transform_spec = $spec;
        $item->protection_revision_id = $choice['protection_revision_id'];
        $item->artifact_id = null;
        $item->qa_state = 'stale';
        $item->version++;
        $item->save();
        $item->draft()->increment('version');
        $job = null;
        if ($choice['kind'] !== 'canvas') {
            $job = app(CreateJob::class)->execute($asset->collection_id, [['stage' => 'transform', 'resource_class' => 'cpu', 'inputs' => ['asset_id' => $asset->id, 'draft_item_id' => $item->id, 'source_sha256' => $asset->sourceFile->sha256, 'transform' => $spec]]]);
        }

        return ['version' => $item->version, 'plan' => $choice, 'job_id' => $job?->id];
    }
}
