<?php

namespace App\Modules\Library\Actions;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Realtime\Actions\RecordEvent;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;

class CorrectPersonCount
{
    public function execute(string $owner, string $id, array $data, bool $undo = false): array
    {
        return DB::transaction(function () use ($owner, $id, $data, $undo) {
            $asset = ImageAsset::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->lockForUpdate()->findOrFail($id);
            VersionConflict::check($asset->version, $data['expected_version']);
            $count = $data['corrected_person_count'] ?? null;
            if ($undo) {
                $history = DB::table('person_review_events')->where('asset_id', $id)->orderByDesc('id')->limit(2)->get();
                abort_if($history->isEmpty() || $history[0]->undo, 409);
                $count = $history->get(1)?->corrected_count;
            }
            DB::table('person_review_events')->insert([
                'asset_id' => $id,
                'actor' => $owner,
                'corrected_count' => $count,
                'reason' => $undo ? 'Отменено ручное исправление' : $data['reason'],
                'undo' => $undo,
                'created_at' => now(),
            ]);
            $this->changed($asset);

            return app(PersonDecision::class)->forAssets([$id])[$id];
        });
    }

    public function changed(ImageAsset $asset): void
    {
        $asset->increment('version');
        DB::table('dataset_drafts')->whereIn('id', DB::table('draft_items')->where('asset_id', $asset->id)->select('draft_id'))->increment('version', 1, ['updated_at' => now()]);
        app(RecordEvent::class)->execute('asset.updated', 'asset', $asset->id, $asset->version, $asset->collection_id, ['analysis' => 'people']);
    }
}
