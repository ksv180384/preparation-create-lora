<?php

namespace Database\Seeders;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Database\Seeder;

class LibraryFixtureSeeder extends Seeder
{
    public function run(): void
    {
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        ImageAsset::factory()->for($collection)->create();
    }
}
