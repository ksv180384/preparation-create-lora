<?php

namespace Database\Factories;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\Owner;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Collection> */
class CollectionFactory extends Factory
{
    protected $model = Collection::class;

    public function definition(): array
    {
        return ['owner_id' => Owner::factory(), 'name' => fake()->words(2, true)];
    }
}
