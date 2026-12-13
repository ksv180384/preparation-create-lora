<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Library\Models\Collection;
use App\Modules\Realtime\Actions\RecordEvent;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;

class SetDraftTrigger
{
    public function execute(string $owner, string $draftId, int $version, ?string $trigger): DatasetDraft
    {
        return DB::transaction(function () use ($owner, $draftId, $version, $trigger) {
            $draft = DatasetDraft::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))
                ->lockForUpdate()->findOrFail($draftId);
            VersionConflict::check($draft->version, $version);
            if ($draft->trigger !== $trigger) {
                $draft->trigger = $trigger;
                $draft->version++;
                $draft->save();
                app(RecordEvent::class)->execute('draft.updated', 'draft', $draftId, $draft->version, $draft->collection_id, []);
            }

            return $draft;
        });
    }
}
