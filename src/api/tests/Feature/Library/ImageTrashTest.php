<?php

namespace Tests\Feature\Library;

use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Datasets\Models\DatasetRevision;
use App\Modules\Exports\Models\Export;
use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Support\Storage\StudioStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImageTrashTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_deletion_removes_the_original_and_preserves_siblings_in_a_batch_and_draft(): void
    {
        $this->getJson('/api/bootstrap');
        $root = sys_get_temp_dir().'/pcl-delete-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        try {
            $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
            [$asset, $sibling] = ImageAsset::factory()->for($collection)->count(2)->create()->all();
            $source = $asset->sourceFile;
            $file = app(StudioStorage::class)->prepare('originals', substr($source->storage_key, strlen('originals/')));
            file_put_contents($file, 'image');
            $draft = DatasetDraft::create(['collection_id' => $collection->id, 'name' => 'Mixed', 'settings_snapshot' => []]);
            $entries = [];
            foreach ([$asset, $sibling] as $entry) {
                $draft->items()->create(['collection_id' => $collection->id, 'asset_id' => $entry->id]);
                $entries[] = ['stage' => 'thumbnail', 'resource_class' => 'cpu', 'inputs' => ['asset_id' => $entry->id]];
            }
            $job = app(CreateJob::class)->execute($collection->id, $entries);
            $url = "/api/images/$asset->id/permanent";
            $this->deleteJson($url, ['expected_version' => 3, 'confirmed' => true])->assertConflict();
            $this->assertFileExists($file);
            $this->deleteJson($url, ['expected_version' => 1, 'confirmed' => true])->assertOk()->assertJsonPath('data.pending', false);
            $this->assertFileDoesNotExist($file);
            $this->assertDatabaseMissing('source_files', ['id' => $source->id]);
            $this->assertSame($sibling->id, $draft->items()->sole()->asset_id);
            $this->assertSame(1, $job->fresh()->total_items);
            $this->getJson('/api/collections/'.$collection->id.'/images')->assertJsonPath('data.0.id', $sibling->id)->assertJsonPath('meta.total', 1);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_export_reference_survives_trash_and_restore(): void
    {
        $this->getJson('/api/bootstrap');
        $root = sys_get_temp_dir().'/pcl-trash-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        try {
            $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')])->id;
            $asset = ImageAsset::factory()->create(['collection_id' => $collection]);
            $source = $asset->sourceFile()->firstOrFail();
            $file = app(StudioStorage::class)->prepare('originals', substr($source->storage_key, strlen('originals/')));
            file_put_contents($file, 'original');
            $draft = DatasetDraft::create(['collection_id' => $collection, 'name' => 'A', 'settings_snapshot' => []]);
            $revision = DatasetRevision::create(['draft_id' => $draft->id, 'draft_version' => 1, 'collection_id' => $collection, 'revision_number' => 1, 'frozen_settings' => [], 'manifest_hash' => hash('sha256', 'manifest')]);
            $revision->items()->create(['collection_id' => $collection, 'asset_id' => $asset->id, 'source_file_id' => $source->id, 'export_basename' => 'one', 'hashes' => ['image' => $source->sha256]]);
            $revision->update(['published_at' => now()]);
            $export = Export::create(['revision_id' => $revision->id, 'revision_published_at' => $revision->published_at, 'root_id' => 'local', 'relative_path' => 'one', 'format' => 'zip', 'manifest_hash' => hash('sha256', 'manifest')]);
            $url = '/api/images/'.$asset->id;
            $this->deleteJson($url.'/permanent', ['expected_version' => 1, 'confirmed' => true])
                ->assertUnprocessable()->assertJsonPath('error.field_errors.image.0', 'Кадр входит в опубликованный набор «A», версия 1. Удаление недоступно.');
            $this->assertDatabaseMissing('pending_image_deletions', ['asset_id' => $asset->id]);
            $this->assertNull($asset->fresh()->deleted_at);
            $this->deleteJson($url, ['expected_version' => 1])->assertOk()->assertJsonPath('data.revision_count', 1)->assertJsonPath('data.export_count', 1);
            $this->get('/api/media/'.$asset->id)->assertNotFound();
            $this->getJson('/api/collections/'.$collection.'/images?state=trash')->assertJsonPath('meta.total', 1);
            $this->assertSame('original', file_get_contents($file));
            $this->assertNotNull($export->fresh());
            $this->postJson($url.'/restore', ['expected_version' => 1])->assertConflict();
            $this->postJson($url.'/restore', ['expected_version' => 2])->assertOk();
            $this->get('/api/media/'.$asset->id)->assertDownload('original');
        } finally {
            File::deleteDirectory($root);
        }
    }
}
