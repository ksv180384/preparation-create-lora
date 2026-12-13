<?php

namespace Database\Factories;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\SourceFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ImageAsset> */
class ImageAssetFactory extends Factory
{
    protected $model = ImageAsset::class;

    public function definition(): array
    {
        return ['collection_id' => Collection::factory(), 'source_file_id' => SourceFile::factory(), 'original_name' => 'sample.png'];
    }
}
