<?php

namespace App\Modules\Library\Actions;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\ProtectionRevision;
use App\Modules\Realtime\Actions\RecordEvent;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveProtection
{
    public function execute(string $owner, string $id, ?string $file, array $data): ?ProtectionRevision
    {
        return DB::transaction(function () use ($owner, $id, $file, $data) {
            $asset = ImageAsset::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->lockForUpdate()->findOrFail($id);
            VersionConflict::check($asset->version, $data['expected_version']);
            $previous = $asset->active_protection_id;
            $revision = $file === null ? null : $this->store($asset, $owner, $file, $data);
            $asset->active_protection_id = $revision?->id;
            if ($previous !== $asset->active_protection_id) {
                $asset->confirmed_protection_id = null;
            }
            $asset->version++;
            $asset->save();
            DB::table('draft_items')->where('asset_id', $id)->update([
                'protection_revision_id' => $revision?->id,
                'artifact_id' => null,
                'qa_state' => 'stale',
                'version' => DB::raw('version+1'),
                'updated_at' => now(),
            ]);
            DB::table('dataset_drafts')->whereIn('id', DB::table('draft_items')->where('asset_id', $id)->select('draft_id'))->increment('version');
            app(RecordEvent::class)->execute('asset.updated', 'asset', $id, $asset->version, $asset->collection_id, ['protection_revision_id' => $revision?->id]);
            if ($previous && $previous !== $revision?->id) {
                app(PruneUnusedMask::class)->afterRevisionChange($previous);
            }

            return $revision;
        }, 3);
    }

    private function store(ImageAsset $asset, string $owner, string $file, array $data): ProtectionRevision
    {
        $normalized = DB::table('asset_outputs as o')->join('artifacts as a', 'a.id', '=', 'o.artifact_id')->where('o.asset_id', $asset->id)->where('o.stage', 'normalize')->first(['a.width', 'a.height']);
        if (! $normalized) {
            throw ValidationException::withMessages(['mask' => 'Дождитесь нормализации исходника.']);
        }
        [$artifact,$bounds] = app(StoreBinaryMask::class)->execute($file, $normalized->width, $normalized->height);
        $manual = empty($data['model']);

        // Processing results pin immutable mask data. Identical saves share the same record.
        return ProtectionRevision::firstOrCreate([
            'asset_id' => $asset->id,
            'source_hash' => $asset->sourceFile()->firstOrFail()->sha256,
            'mask_artifact_id' => $artifact,
            'normalized_width' => $normalized->width,
            'normalized_height' => $normalized->height,
            'margin' => round((float) $data['margin'], 5),
            'model' => $data['model'] ?? null,
            'model_version' => $data['model_version'] ?? null,
            'confidence' => isset($data['confidence']) ? round((float) $data['confidence'], 5) : null,
            'manual_author' => $manual ? $owner : null,
            'review_state' => $manual && ($data['confirmed'] ?? false) ? 'confirmed' : 'needs_review',
        ], [
            'bounds' => $bounds,
            'created_at' => now(),
        ]);
    }
}
