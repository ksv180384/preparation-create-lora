<?php

namespace Tests\Feature\Datasets;

use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Datasets\Models\DatasetRevision;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Exports\Models\Export;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatasetSnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_removal_is_scoped_to_one_publication_and_keeps_its_existing_export(): void
    {
        $this->getJson('/api/bootstrap')->assertOk();
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $make = function (Collection $collection, int $number) {
            $draft = DatasetDraft::create(['collection_id' => $collection->id, 'name' => 'Test', 'settings_snapshot' => []]);

            return DatasetRevision::create([
                'collection_id' => $collection->id, 'draft_id' => $draft->id, 'draft_version' => 1,
                'revision_number' => $number, 'frozen_settings' => ['items' => []],
                'manifest_hash' => hash('sha256', $draft->id), 'published_at' => now(),
            ]);
        };
        $remove = $make($collection, 1);
        $keep = $make($collection, 2);
        $foreign = $make(Collection::factory()->create(), 1);
        $export = Export::create([
            'revision_id' => $remove->id, 'revision_published_at' => $remove->published_at,
            'root_id' => 'exports', 'relative_path' => 'test.zip', 'format' => 'zip',
            'status' => 'ready', 'manifest_hash' => $remove->manifest_hash,
        ]);
        $this->deleteJson('/api/revisions/'.$foreign->id)->assertNotFound();
        $url = '/api/revisions/'.$remove->id;
        $this->deleteJson($url)->assertNoContent();
        $this->deleteJson($url)->assertNoContent();
        $this->getJson("/api/collections/$collection->id/revisions")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $keep->id);
        $this->postJson($url.'/fork')->assertNotFound();
        $this->postJson($url.'/exports', ['format' => 'zip'])->assertNotFound();
        $this->getJson('/api/exports/'.$export->id)->assertOk()->assertJsonPath('data.status', 'ready');
        $this->getJson("/api/collections/$collection->id/exports")->assertOk()->assertJsonPath('data.0.id', $export->id);
        $this->assertDatabaseHas('dataset_drafts', ['id' => $remove->draft_id]);
        $this->assertDatabaseCount('dataset_revision_removals', 1);
    }

    public function test_two_drafts_and_export_keep_independent_versions(): void
    {
        $asset = ImageAsset::factory()->create();
        $collection = $asset->collection_id;
        $first = DatasetDraft::create(['collection_id' => $collection, 'name' => 'A', 'settings_snapshot' => ['size' => 512]]);
        $second = DatasetDraft::create(['collection_id' => $collection, 'name' => 'B', 'settings_snapshot' => ['size' => 768]]);
        foreach ([$first, $second] as $draft) {
            $draft->items()->create(['collection_id' => $collection, 'asset_id' => $asset->id]);
        }
        $first->items()->update(['included' => false]);
        $this->assertTrue($second->items()->firstOrFail()->included);
        $this->assertSame(3, $first->refresh()->version);
        $this->assertSame(2, $second->refresh()->version);
        $revision = DatasetRevision::create([
            'draft_id' => $first->id, 'draft_version' => $first->version, 'collection_id' => $collection,
            'revision_number' => 1, 'frozen_settings' => $first->settings_snapshot, 'manifest_hash' => hash('sha256', 'manifest'),
        ]);
        $item = $revision->items()->create([
            'collection_id' => $collection, 'asset_id' => $asset->id, 'source_file_id' => $asset->source_file_id,
            'export_basename' => '001', 'hashes' => ['image' => $asset->sourceFile->sha256],
        ]);
        $revision->update(['published_at' => now()]);
        $export = Export::create([
            'revision_id' => $revision->id, 'revision_published_at' => $revision->published_at,
            'root_id' => 'local', 'relative_path' => 'batch/one', 'format' => 'folder', 'manifest_hash' => $revision->manifest_hash,
        ]);
        $download = '/api/exports/'.$export->id.'/download';
        $this->getJson($download)->assertUnauthorized();
        $this->withSession(['owner_id' => config('studio.owner_id')])->getJson($download)->assertNotFound();
        $first->update(['settings_snapshot' => ['size' => 1024]]);
        $this->assertSame(['size' => 512], $export->revision->frozen_settings);
        $other = ImageAsset::factory()->for($asset->collection)->create();
        $this->assertRejected(fn () => $revision->update(['revision_number' => 2]));
        $this->assertRejected(fn () => $item->update(['export_basename' => 'changed']));
        $this->assertRejected(fn () => $item->delete());
        $this->assertRejected(fn () => $revision->items()->create([
            'collection_id' => $collection, 'asset_id' => $other->id, 'source_file_id' => $other->source_file_id,
            'export_basename' => '002', 'hashes' => [],
        ]));
        $foreign = ImageAsset::factory()->create();
        $this->assertRejected(fn () => DraftItem::create(['collection_id' => $collection, 'draft_id' => $first->id, 'asset_id' => $foreign->id]));
    }

    private function assertRejected(callable $change): void
    {
        try {
            DB::transaction($change);
            $this->fail('Database accepted an invalid change');
        } catch (QueryException $error) {
            $this->assertNotEmpty($error->getCode());
        }
    }
}
