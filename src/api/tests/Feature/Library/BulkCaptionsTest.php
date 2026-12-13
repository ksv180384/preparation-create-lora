<?php

namespace Tests\Feature\Library;

use App\Modules\Datasets\Actions\SaveCaption;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\SourceFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BulkCaptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_filter_freezes_all_500_and_undo_preserves_later_edits(): void
    {
        $owner = config('studio.owner_id');
        $this->withSession(['owner_id' => $owner]);
        $c = Collection::factory()->create(['owner_id' => $owner]);
        $src = SourceFile::factory()->create();
        $assets = ImageAsset::factory()->count(500)->create(['collection_id' => $c->id, 'source_file_id' => $src->id, 'relative_import_path' => 'photo.png']);
        $save = app(SaveCaption::class);
        foreach ($assets->take(4) as $a) {
            $save->execute($a, $a->refresh()->version, 'old caption');
        }
        DB::table('image_assets')->whereIn('id', $assets->take(3)->pluck('id'))->update(['base_caption_locked' => false]);
        $before = $this->postJson('/api/collections/'.$c->id.'/caption-batches', ['scope' => 'filtered', 'filters' => ['q' => 'photo'], 'find' => 'old', 'replace' => 'new'])->assertOk()->json('data');
        $this->assertCount(500, $before['entries']);
        $this->assertCount(3, array_filter($before['entries'], fn ($r) => $r['state'] === 'ready'));
        $this->assertCount(1, array_filter($before['entries'], fn ($r) => $r['state'] === 'locked'));
        $save->execute($assets[0], $assets[0]->refresh()->version, 'edit before apply');
        $url = '/api/caption-batches/'.$before['id'];
        $applied = $this->postJson($url.'/apply')->assertOk()->json('data.entries');
        $this->assertCount(1, array_filter($applied, fn ($r) => $r['state'] === 'conflict'));
        $save->execute($assets[1], $assets[1]->refresh()->version, 'keep me');
        $undo = $this->postJson($url.'/undo')->assertOk()->json('data.entries');
        $this->assertCount(1, array_filter($undo, fn ($r) => $r['state'] === 'undo_conflict'));
        $this->assertCount(1, array_filter($undo, fn ($r) => $r['state'] === 'undone'));
    }
}
