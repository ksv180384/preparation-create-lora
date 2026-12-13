<?php

namespace App\Modules\Library\Actions;

use App\Modules\Library\Models\Collection;

class CreateCollection
{
    public function execute(string $ownerId, array $fields): Collection
    {
        $collection = new Collection($fields);
        $collection->owner_id = $ownerId;
        $collection->save();

        return $collection->refresh();
    }
}
