<?php

namespace Tests\Feature\Datasets;

use App\Modules\Datasets\Actions\SaveCaption;
use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaptionHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_history_and_generated_proposals_are_isolated_by_target(): void
    {
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $asset = ImageAsset::factory()->for($collection)->create();
        $draft = DatasetDraft::create(['collection_id' => $collection->id, 'name' => 'Draft', 'settings_snapshot' => []]);
        $item = $draft->items()->create(['collection_id' => $collection->id, 'asset_id' => $asset->id]);
        $save = new SaveCaption;
        $imported = $save->execute($asset, 1, 'source caption', 'imported');
        $this->assertTrue((bool) $asset->refresh()->base_caption_locked);
        $url = "/api/drafts/$draft->id/items/$item->id/caption";
        $this->getJson('/api/bootstrap')->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.text', 'source caption')->assertJsonPath('data.from_source', true);
        $this->assertSame('confirmed', $item->refresh()->caption_review_state);
        $manual = $this->patchJson($url, ['expected_version' => 2, 'text' => '  new text  '])
            ->assertOk()->assertJsonPath('data.locked', true)->assertJsonPath('data.from_source', false)->assertJsonPath('data.version', 3)->json('data.revision_id');
        $this->patchJson($url, ['expected_version' => 1, 'text' => 'old edit'])->assertConflict()->assertJsonPath('error.current_version', 3);
        foreach ([1 => 'version_changed', 3 => 'locked'] as $expected => $reason) {
            $proposal = $save->execute($item, $expected, 'automatic', 'generated', hash('sha256', 'input'));
            $this->assertDatabaseHas('caption_proposals', ['caption_revision_id' => $proposal->id, 'conflict_reason' => $reason]);
        }
        $this->getJson($url)->assertOk()->assertJsonPath('data.revision_id', $manual)->assertJsonPath('data.text', '  new text  ');
        $this->assertSame(4, $draft->refresh()->version);
        $this->assertSame($imported->id, $asset->refresh()->base_caption_revision_id);
        $this->patchJson($url, ['expected_version' => 3, 'text' => 'next'])->assertOk()->assertJsonPath('data.version', 4);
        $this->assertDatabaseHas('caption_revisions', ['id' => $manual, 'text' => '  new text  ']);
        $this->expectException(QueryException::class);
        CaptionRevision::whereKey($manual)->update(['text' => 'overwrite history']);
    }

    public function test_existing_frames_reuse_source_text_and_keep_independent_draft_edits(): void
    {
        $collection = Collection::factory()->create();
        $asset = ImageAsset::factory()->for($collection)->create();
        $save = new SaveCaption;
        $source = $save->execute($asset, 1, 'original description');
        $makeItem = function (?array $transform = null) use ($collection, $asset) {
            $draft = DatasetDraft::create(['collection_id' => $collection->id, 'name' => 'Frames', 'settings_snapshot' => []]);

            return $draft->items()->create(['collection_id' => $collection->id, 'asset_id' => $asset->id, 'transform_spec' => $transform]);
        };
        $plain = $makeItem();
        $cropped = $makeItem(['crop' => [0, 0, 0.5, 1]]);
        $edited = $makeItem();
        $own = $save->execute($edited, 1, '');

        $migration = require database_path('migrations/2026_12_02_175455_inherit_source_descriptions_for_empty_draft_items.php');
        $migration->up();
        $migration->up();
        $this->assertSame($source->id, $plain->refresh()->active_caption_id);
        $this->assertSame('confirmed', $plain->caption_review_state);
        $this->assertSame(2, $plain->version);
        $this->assertSame('needs_review', $cropped->refresh()->caption_review_state);
        $this->assertSame($own->id, $edited->refresh()->active_caption_id);

        $late = $makeItem(['crop' => [0, 0, 0.75, 1]]);
        $next = $save->execute($asset, 2, 'new source description');
        $this->assertSame($next->id, $late->refresh()->active_caption_id);
        $this->assertSame($next->id, $plain->refresh()->active_caption_id);
        $this->assertSame('confirmed', $late->caption_review_state);
        $this->assertSame($source->id, $cropped->refresh()->active_caption_id);
        $this->assertSame($own->id, $edited->refresh()->active_caption_id);
    }
}
