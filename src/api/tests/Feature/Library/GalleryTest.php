<?php

namespace Tests\Feature\Library;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GalleryTest extends TestCase
{
    use RefreshDatabase;

    public function test_selection_returns_versions_only_for_requested_active_images_in_the_owned_collection(): void
    {
        $this->getJson('/api/bootstrap');
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $assets = ImageAsset::factory()->count(3)->create(['collection_id' => $collection->id]);
        $assets[1]->delete();
        $foreign = ImageAsset::factory()->create();
        $selection = ['asset_ids' => [$assets[0]->id, $assets[1]->id, $foreign->id]];
        $url = '/api/collections/'.$collection->id.'/images/selection';

        $this->postJson($url, $selection)->assertOk()->assertExactJson(['data' => [[
            'id' => $assets[0]->id,
            'original_name' => $assets[0]->original_name,
            'version' => $assets[0]->fresh()->version,
        ]]]);
        $this->postJson('/api/collections/'.$foreign->collection_id.'/images/selection', $selection)->assertNotFound();
        $this->postJson($url, ['asset_ids' => ['invalid']])->assertUnprocessable();
    }

    public function test_filter_sort_cursor_and_owner(): void
    {
        $this->getJson('/api/bootstrap');
        $c = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        foreach (['b', 'a', 'z'] as $name) {
            ImageAsset::factory()->create(['collection_id' => $c->id, 'original_name' => $name.'.png', 'relative_import_path' => 'set/'.$name.'.png']);
        }
        $base = '/api/collections/'.$c->id.'/images?sort=name&limit=1';
        $first = $this->getJson($base)->assertOk()->assertJsonPath('data.0.original_name', 'a.png')->assertJsonPath('meta.total', 3);
        $ids = '/api/collections/'.$c->id.'/images/ids';
        $this->getJson($ids)->assertOk()->assertJsonCount(3, 'data');
        $this->getJson($ids.'?q=a.png')->assertExactJson(['data' => [$first->json('data.0.id')]]);
        $this->getJson('/api/collections/'.Collection::factory()->create()->id.'/images/ids')->assertNotFound();
        $this->getJson($base.'&cursor='.urlencode($first->json('meta.next_cursor')))->assertOk()->assertJsonPath('data.0.original_name', 'b.png');
        $this->getJson($base.'&q=z')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.original_name', 'z.png')->assertJsonPath('data.0.thumbnail_id', null);
        $this->getJson('/api/collections/'.Collection::factory()->create()->id.'/images')->assertNotFound();
    }
}
