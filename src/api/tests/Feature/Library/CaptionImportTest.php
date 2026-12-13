<?php

namespace Tests\Feature\Library;

use App\Modules\Datasets\Actions\SaveCaption;
use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Library\Jobs\VerifyUpload;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\ImportItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class CaptionImportTest extends TestCase
{
    use RefreshDatabase;

    private function batch(string $collection, array $files): array
    {
        $manifest = [];
        foreach ($files as $path => $bytes) {
            $manifest[] = ['relative_path' => $path, 'bytes' => strlen($bytes), 'upload_key' => (string) Str::uuid()];
        }
        $id = $this->postJson('/api/collections/'.$collection.'/imports', ['files' => $manifest])->assertCreated()->json('data.id');
        $items = [];
        foreach ($manifest as $entry) {
            $path = $entry['relative_path'];
            $item = $this->post('/api/imports/'.$id.'/files', ['upload_key' => $entry['upload_key'], 'file' => UploadedFile::fake()->createWithContent(basename($path), $files[$path])])->assertAccepted()->json('data.id');
            app()->call([new VerifyUpload($item), 'handle']);
            $items[$path] = ImportItem::findOrFail($item);
        }

        return $items;
    }

    public function test_path_pairs_survive_order_and_protect_manual_caption(): void
    {
        Queue::fake();
        $root = sys_get_temp_dir().'/pcl-pairs-'.Str::uuid();
        mkdir($root);
        config(['studio.storage_root' => $root]);
        try {
            $this->getJson('/api/bootstrap');
            $c = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
            ob_start();
            imagepng(imagecreatetruecolor(2, 2));
            $a = ob_get_clean();
            ob_start();
            imagepng(imagecreatetruecolor(2, 3));
            $b = ob_get_clean();
            $rows = $this->batch($c->id, ['a/x.txt' => 'первая', 'b/x.png' => $b, 'a/x.png' => $a, 'b/x.txt' => 'вторая', 'c/x.txt' => 'без пары']);
            foreach (['a' => 'первая', 'b' => 'вторая'] as $dir => $text) {
                $asset = ImageAsset::findOrFail($rows[$dir.'/x.png']->asset_id);
                $rev = CaptionRevision::findOrFail($asset->base_caption_revision_id);
                $this->assertSame($text, $rev->text);
                $this->assertSame('imported', $rev->source);
                $this->assertTrue((bool) $asset->base_caption_locked);
            }
            $this->assertSame('unmatched', $rows['c/x.txt']->fresh()->status);
            app(SaveCaption::class)->execute($asset, $asset->version, 'ручная', 'manual');
            $again = $this->batch($c->id, ['b/x.png' => $b, 'b/x.txt' => 'другая']);
            $this->assertSame('conflict', $again['b/x.txt']->fresh()->status);
            $this->assertSame('ручная', CaptionRevision::findOrFail($asset->fresh()->base_caption_revision_id)->text);
        } finally {
            File::deleteDirectory($root);
        }
    }
}
