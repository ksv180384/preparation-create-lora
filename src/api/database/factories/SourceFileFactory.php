<?php

namespace Database\Factories;

use App\Modules\Library\Models\SourceFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SourceFile> */
class SourceFileFactory extends Factory
{
    protected $model = SourceFile::class;

    public function definition(): array
    {
        $sha = hash('sha256', fake()->uuid());

        return ['sha256' => $sha, 'storage_key' => 'originals/'.$sha, 'byte_size' => 80, 'mime' => 'image/png', 'width' => 16, 'height' => 16];
    }
}
