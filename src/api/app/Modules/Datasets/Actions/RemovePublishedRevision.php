<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\DatasetRevision;
use App\Modules\Library\Models\Collection;
use Illuminate\Support\Facades\DB;

class RemovePublishedRevision
{
    public function execute(string $owner, string $id): void
    {
        DB::transaction(function () use ($owner, $id) {
            $revision = DatasetRevision::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))
                ->whereNotNull('published_at')
                ->lockForUpdate()
                ->findOrFail($id);
            DB::table('dataset_revision_removals')->insertOrIgnore(['revision_id' => $revision->id, 'removed_at' => now()]);
        });
    }
}
