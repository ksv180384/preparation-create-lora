<?php

namespace Tests\Feature\Library;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_library_counts_only_active_images_of_each_collection(): void
    {
        $this->getJson('/api/bootstrap');
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $assets = ImageAsset::factory()->for($collection)->count(3)->create();
        $assets[0]->delete();
        ImageAsset::factory()->create();

        $this->getJson('/api/collections')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.assets_count', 2)
            ->assertJsonStructure(['data' => [['cover_thumbnail_id']]])
            ->assertJsonPath('data.0.cover_thumbnail_id', null);
    }

    public function test_owner_can_edit_archive_trash_and_restore_without_losing_archive_state(): void
    {
        $this->getJson('/api/collections')->assertUnauthorized();
        $this->getJson('/api/bootstrap')->assertOk();
        $created = $this->postJson('/api/collections', ['name' => 'Alice'])->assertCreated()->assertJsonPath('data.version', 1);
        $url = '/api/collections/'.$created->json('data.id');
        $this->patchJson($url, ['name' => 'Alicia', 'expected_version' => 1])->assertOk()->assertJsonPath('data.version', 2);
        $this->patchJson($url, ['name' => 'Stale', 'expected_version' => 1])->assertConflict()->assertJsonPath('error.current_version', 2);
        $this->getJson('/api/collections?q=Alicia')->assertJsonCount(1, 'data');
        $this->patchJson($url, ['archived' => true, 'expected_version' => 2])->assertOk();
        $this->getJson('/api/collections')->assertJsonCount(0, 'data');
        $this->getJson('/api/collections?state=archived')->assertJsonCount(1, 'data');
        $this->deleteJson($url, ['expected_version' => 3])->assertOk();
        $this->getJson('/api/collections?state=trash')->assertJsonCount(1, 'data');
        $this->getJson($url)->assertNotFound();
        $this->postJson($url.'/restore', ['expected_version' => 4])->assertOk()->assertJsonPath('data.version', 5);
        $this->patchJson($url, ['archived' => false, 'expected_version' => 5])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.name', 'Alicia');
    }

    public function test_crop_resolution_is_scoped_to_the_collection_and_can_be_cleared(): void
    {
        $this->getJson('/api/bootstrap')->assertOk();
        $url = '/api/collections/'.$this->postJson('/api/collections', ['name' => 'Portraits'])->json('data.id');
        foreach ([[0, 512], [8193, 512], [512], [512, null], ['width' => 512, 'height' => 512]] as $invalid) {
            $this->patchJson($url, ['expected_version' => 1, 'crop_resolution' => $invalid])->assertUnprocessable();
        }
        $this->patchJson($url, ['expected_version' => 1, 'crop_resolution' => [640, 960]])->assertOk();
        $this->getJson($url)->assertJsonPath('data.crop_resolution', [640, 960]);
        $this->patchJson($url, ['expected_version' => 1, 'crop_resolution' => null])->assertConflict();
        $this->patchJson($url, ['expected_version' => 2, 'crop_resolution' => null])->assertOk()->assertJsonPath('data.crop_resolution', null);
    }

    public function test_foreign_collection_is_hidden_from_reads_and_writes(): void
    {
        $other = Collection::factory()->create();
        $this->getJson('/api/bootstrap')->assertOk();
        $this->getJson('/api/collections')->assertJsonCount(0, 'data');
        $url = '/api/collections/'.$other->id;
        $this->getJson($url)->assertNotFound();
        $this->deleteJson($url, ['expected_version' => 1])->assertNotFound();
        $this->patchJson($url, ['name' => 'Other', 'expected_version' => 1])->assertNotFound();
        $this->postJson('/api/collections', ['name' => ''])->assertUnprocessable();
    }
}
