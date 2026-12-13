<?php

namespace Tests\Feature\Library;

use App\Modules\Library\Actions\VerifyImage;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImportItem;
use App\Modules\Library\Models\SourceFile;
use App\Support\Storage\StudioStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    protected string $root;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->root = sys_get_temp_dir().'/pcl-import-'.Str::uuid();
        mkdir($this->root);
        config(['studio.storage_root' => $this->root]);
        $this->getJson('/api/bootstrap')->assertOk();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_dimensions_are_capped_before_decoding(): void
    {
        $verify = app(VerifyImage::class);
        $verify->checkDimensions(10000, 5000);
        $this->expectException(\DomainException::class);
        $verify->checkDimensions(10000, 5001);
    }

    public function test_failed_sibling_preserves_two_images_with_the_same_basename(): void
    {
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $files = [];
        $entries = [];
        foreach (['first', 'second', 'broken'] as $index => $directory) {
            ob_start();
            imagepng(imagecreatetruecolor(5 + $index, 3));
            $bytes = ob_get_clean();
            $key = (string) Str::uuid();
            $files[$key] = $index === 2 ? str_repeat('!', strlen($bytes)) : $bytes;
            $entries[] = ['upload_key' => $key, 'relative_path' => $directory.'/frame.png', 'bytes' => strlen($bytes)];
        }
        $batch = $this->postJson('/api/collections/'.$collection->id.'/imports', ['files' => $entries])->assertCreated()->json('data.id');
        $states = [];
        foreach ($files as $key => $bytes) {
            $id = $this->post('/api/imports/'.$batch.'/files', ['upload_key' => $key, 'file' => UploadedFile::fake()->createWithContent('frame.png', $bytes)])->assertAccepted()->json('data.id');
            app(VerifyImage::class)->execute($id);
            $states[] = ImportItem::findOrFail($id)->status;
        }
        $this->assertSame(['ready', 'ready', 'failed'], $states);
        $this->assertDatabaseCount('image_assets', 2);
        foreach (SourceFile::all() as $source) {
            $path = app(StudioStorage::class)->path('originals', substr($source->storage_key, strlen('originals/')));
            $this->assertSame($source->sha256, hash_file('sha256', $path));
        }
    }

    public function test_bytes_ownership_replay_and_limits(): void
    {
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $url = '/api/collections/'.$collection->id.'/imports';
        ob_start();
        imagepng(imagecreatetruecolor(5, 3));
        $png = ob_get_clean();
        $key = (string) Str::uuid();
        $entry = ['upload_key' => $key, 'relative_path' => 'папка/a.png', 'bytes' => strlen($png)];
        $batch = $this->postJson($url, ['files' => [$entry]])->assertCreated()->json('data.id');
        $send = fn ($bytes) => $this->post('/api/imports/'.$batch.'/files', ['upload_key' => $key, 'file' => UploadedFile::fake()->createWithContent('a.png', $bytes)], ['Accept' => 'application/json']);
        $id = $send($png)->assertAccepted()->json('data.id');
        app(VerifyImage::class)->execute($id);
        $send($png)->assertAccepted()->assertJsonPath('data.id', $id);
        $send(str_repeat('b', strlen($png)))->assertConflict();
        $this->assertDatabaseCount('image_assets', 1);
        $this->assertSame($png, file_get_contents(app(StudioStorage::class)->path('originals', substr(SourceFile::sole()->storage_key, strlen('originals/')))));
        $this->getJson('/api/imports/'.$batch)->assertJsonPath('data.items.0.status', 'ready');
        $this->postJson($url, ['files' => [[...$entry, 'bytes' => 52428801]]])->assertStatus(413);
        $this->postJson($url, ['files' => [[...$entry, 'relative_path' => '../a.png']]])->assertUnprocessable();
        $batch = $this->postJson($url, ['files' => [$entry]])->assertCreated()->json('data.id');
        $bad = $this->post('/api/imports/'.$batch.'/files', ['upload_key' => $key, 'file' => UploadedFile::fake()->createWithContent('a.png', str_repeat('!', strlen($png)))])->assertAccepted()->json('data.id');
        app(VerifyImage::class)->execute($bad);
        $this->assertSame('failed', ImportItem::findOrFail($bad)->status);
        $foreign = Collection::factory()->create();
        $this->postJson('/api/collections/'.$foreign->id.'/imports', ['files' => [$entry]])->assertNotFound();
    }
}
