<?php

namespace App\Modules\Library\Actions;

use App\Modules\Library\Models\Collection;
use App\Support\VersionConflict;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UpdateCollection
{
    public function execute(string $ownerId, string $id, int $expectedVersion, array $fields, string $operation): Collection
    {
        return DB::transaction(function () use ($ownerId, $id, $expectedVersion, $fields, $operation) {
            $query = $operation === 'restore' ? Collection::onlyTrashed() : Collection::query();
            $collection = $query->where('owner_id', $ownerId)->lockForUpdate()->findOrFail($id);
            VersionConflict::check($collection->version, $expectedVersion);
            $collection->fill(Arr::only($fields, ['name', 'image_kind', 'description', 'crop_resolution']));
            if (array_key_exists('archived', $fields)) {
                $collection->archived_at = $fields['archived'] ? ($collection->archived_at ?? now()) : null;
            }
            if ($operation === 'trash') {
                $collection->deleted_at = now();
            } elseif ($operation === 'restore') {
                $collection->deleted_at = null;
            }
            $collection->version++;
            $collection->save();

            return $collection;
        });
    }
}
