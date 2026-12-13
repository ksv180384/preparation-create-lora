<?php

namespace Database\Factories;

use App\Modules\Library\Models\Owner;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Owner> */
class OwnerFactory extends Factory
{
    protected $model = Owner::class;

    public function definition(): array
    {
        return ['name' => fake()->name()];
    }
}
