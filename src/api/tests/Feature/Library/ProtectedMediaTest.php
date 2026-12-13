<?php

namespace Tests\Feature\Library;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Support\Storage\StudioStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class ProtectedMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_media_and_storage_boundaries(): void
    {
        $root = sys_get_temp_dir().'/studio-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        $storage = new StudioStorage;
        $asset = ImageAsset::factory()->create();
        $source = $asset->sourceFile()->firstOrFail();
        $path = $storage->prepare('originals', basename($source->storage_key));
        file_put_contents($path, 'sample');
        try {
            $uri = '/api/media/'.$asset->id;
            $this->getJson($uri)->assertUnauthorized();
            $this->withSession(['owner_id' => config('studio.owner_id')])->getJson($uri)->assertNotFound();
            $local = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
            $asset->collection()->associate($local)->save();
            $this->get($uri)->assertDownload('original');
            symlink(sys_get_temp_dir(), $root.'/originals/link');
            foreach (['../file', '/abs', 'a//b', 'link/file', 'a\\b'] as $invalid) {
                try {
                    $storage->path('originals', $invalid);
                    $this->fail('Invalid path accepted');
                } catch (InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        } finally {
            File::deleteDirectory($root);
        }
    }
}
