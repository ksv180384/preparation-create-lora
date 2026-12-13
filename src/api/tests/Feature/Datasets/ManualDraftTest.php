<?php

namespace Tests\Feature\Datasets;

use App\Modules\Datasets\Actions\TrainerProfile;
use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Actions\RegisterSourceFile;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\ProtectionRevision;
use App\Support\Storage\StudioStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManualDraftTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_source_exclusions_are_archived_without_filtering_the_gallery(): void
    {
        $this->getJson('/api/bootstrap')->assertOk();
        $library = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $asset = ImageAsset::factory()->for($library)->create();
        $migration = require database_path('migrations/2026_12_03_013200_archive_source_suitability_ratings.php');
        $migration->down();
        DB::table('image_assets')->where('id', $asset->id)->update(['review_decision' => 'excluded', 'review_reason' => 'Старая отметка']);
        $migration->up();

        $this->assertDatabaseHas('archived_source_ratings', ['asset_id' => $asset->id, 'decision' => 'excluded', 'reason' => 'Старая отметка']);
        $this->getJson("/api/collections/$library->id/images?review=accepted")->assertOk()
            ->assertJsonPath('data.0.id', $asset->id)->assertJsonMissingPath('data.0.review_decision');
        $this->getJson("/api/images/$asset->id")->assertOk()->assertJsonMissingPath('data.review_reason');
        $this->getJson("/api/collections/$library->id/quality")->assertOk()->assertJsonMissingPath('data.review');
    }

    public function test_gallery_preview_only_creates_a_draft_when_the_exact_crop_is_confirmed(): void
    {
        $owner = config('studio.owner_id');
        $library = Collection::factory()->create(['owner_id' => $owner]);
        $asset = ImageAsset::factory()->for($library)->create();
        $maskId = (string) Str::uuid();
        DB::table('mask_artifacts')->insert(['id' => $maskId, 'sha256' => str_repeat('a', 64), 'storage_key' => 'mask.png', 'bytes' => 80, 'created_at' => now()]);
        $mask = ProtectionRevision::create(['asset_id' => $asset->id, 'mask_artifact_id' => $maskId, 'source_hash' => $asset->sourceFile->sha256,
            'normalized_width' => 1600, 'normalized_height' => 1000, 'bounds' => [0.2, 0.1, 0.6, 0.9], 'margin' => 0.02, 'created_at' => now(), 'review_state' => 'confirmed']);
        $asset->active_protection_id = $mask->id;
        $asset->save();
        $path = "/api/images/$asset->id/geometry-plan";
        $context = "/api/images/$asset->id/frame-drafts";
        $data = ['expected_version' => $asset->refresh()->version, 'targets' => [[768, 768]]];
        $this->withSession(['owner_id' => $owner])->getJson($context)->assertOk()->assertJsonPath('data.drafts', []);
        $plan = $this->postJson($path, $data)->assertOk()->json('data.options.1');
        $this->assertSame('crop_scale', $plan['kind']);
        $this->assertDatabaseCount('dataset_drafts', 0);
        $manualCrop = [150, 40, 940, 940];
        $confirm = $data + ['key' => $plan['key'], 'confirmed' => true, 'crop_px' => $manualCrop, 'profile_id' => 'minimax-h3-image'];
        foreach ([[400, 0, 1000, 1000], [150, 0, 999, 1000], [10, 0, 1650, 1650], [310, 100, 700, 700]] as $invalid) {
            $this->postJson($path.'/confirm', ['crop_px' => $invalid] + $confirm)->assertUnprocessable();
        }
        $this->postJson($path.'/confirm', ['targets' => [[256, 256]]] + $confirm)->assertUnprocessable();
        $original = $this->postJson($path, $data)->assertOk()->json('data.options.0.key');
        $this->postJson($path.'/confirm', ['key' => $original] + $confirm)->assertUnprocessable();
        $this->assertDatabaseCount('dataset_drafts', 0);
        $headers = ['Idempotency-Key' => (string) Str::uuid()];
        $saved = $this->postJson($path.'/confirm', $confirm, $headers)->assertOk()->json('data');
        $this->assertSame('minimax-h3-image', DatasetDraft::findOrFail($saved['draft_id'])->profile_id);
        $this->postJson($path.'/confirm', $confirm, $headers)->assertOk()->assertJsonPath('data.item_id', $saved['item_id']);
        $this->assertDatabaseCount('dataset_drafts', 1);
        $this->getJson($context)->assertOk()->assertJsonPath('data.drafts.0.job', $saved['job_id'])->assertJsonPath('data.drafts.0.plan.crop_px', $manualCrop);
        $this->assertNotSame($plan['key'], $saved['plan']['key']);
        $this->assertEqualsWithDelta(768 / 940, $saved['plan']['scale'], 0.000001);
        $transform = JobItem::where('job_id', $saved['job_id'])->sole()->inputs['transform'];
        $this->assertEquals([150 / 1600, 40 / 1000, 940 / 1600, 940 / 1000], $transform['crop']);
        $existing = '/api/drafts/'.$saved['draft_id'].'/items/'.$saved['item_id'].'/geometry-plan';
        $next = ['expected_version' => $saved['version'], 'targets' => [[512, 640]]];
        $key = $this->postJson($existing, $next)->assertOk()->json('data.options.1.key');
        $this->postJson($existing.'/confirm', $next + ['key' => $key, 'confirmed' => true, 'crop_px' => [260, 30, 760, 950]])
            ->assertOk()->assertJsonPath('data.plan.canvas', [512, 640])->assertJsonPath('data.plan.crop_px', [260, 30, 760, 950]);
        $this->assertDatabaseCount('dataset_drafts', 1);
    }

    public function test_independent_selection_pinning_and_technical_blocks(): void
    {
        $this->getJson('/api/bootstrap');
        $root = sys_get_temp_dir().'/pcl-draft-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        try {
            $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')])->id;
            $bytes = 'valid immutable source';
            $source = app(RegisterSourceFile::class)->execute(hash('sha256', $bytes), strlen($bytes), 'image/png', 4, 4);
            $path = app(StudioStorage::class)->prepare('originals', substr($source->storage_key, strlen('originals/')));
            file_put_contents($path, $bytes);
            $asset = ImageAsset::factory()->create(['collection_id' => $collection, 'source_file_id' => $source->id]);
            $blocked = ImageAsset::factory()->create(['collection_id' => $collection, 'technical_block_code' => 'MULTIPLE_PEOPLE']);
            $this->patchJson('/api/images/'.$asset->id, ['expected_version' => 1, 'review_decision' => 'excluded'])->assertStatus(405);
            $base = '/api/collections/'.$collection.'/drafts';
            $catalog = collect($this->getJson('/api/trainer-profiles')->assertOk()->json('data'))->keyBy('id');
            $this->assertSame([1024], $catalog['minimax-h3-image']['resolutions']);
            $this->assertTrue($catalog['flux1']['selectable']);
            $this->postJson($base, ['name' => 'Ошибочный профиль', 'asset_ids' => [$asset->id], 'profile_id' => 'invalid'])->assertUnprocessable();
            $gallery = "/api/collections/$collection/images";
            $this->getJson($gallery)->assertOk()->assertJsonPath('data.0.draft_preparation', []);
            $create = fn ($name) => $this->postJson($base, ['name' => $name, 'asset_ids' => [$asset->id, $blocked->id]])->assertCreated()->json('data.id');
            $trainerId = $this->postJson($base, ['name' => 'Klein', 'asset_ids' => [$asset->id], 'profile_id' => TrainerProfile::KLEIN])->assertCreated()->json('data.id');
            $trainerDraft = DatasetDraft::findOrFail($trainerId);
            $profile = $trainerDraft->settings_snapshot['trainer_profile'];
            $this->assertSame('verified', $profile['status']);
            $this->assertSame('2', $trainerDraft->profile_revision);
            $this->assertSame($profile['revision'], $trainerDraft->profile_revision);
            $this->assertArrayHasKey('train.yaml', $trainerDraft->settings_snapshot['trainer_files']);
            $first = $create('Первый');
            $second = $create('Второй');
            $item = DraftItem::where('draft_id', $first)->where('asset_id', $asset->id)->sole();
            $deny = DraftItem::where('draft_id', $first)->where('asset_id', $blocked->id)->sole();
            $this->patchJson("/api/drafts/$first/items/$item->id", ['expected_version' => 1, 'included' => false, 'pinned' => true])->assertOk();
            $this->assertTrue(DraftItem::where('draft_id', $second)->where('asset_id', $asset->id)->sole()->included);
            $cards = collect($this->getJson($gallery)->assertOk()->json('data'))->keyBy('id');
            $variants = collect($cards[$asset->id]['draft_preparation'])->keyBy('draft_id');
            $this->assertCount(3, $variants);
            $this->assertSame(TrainerProfile::KLEIN, $variants[$trainerId]['profile_id']);
            $this->assertSame('universal-image-caption-v1', $variants[$first]['profile_id']);
            $this->assertSame(['prepare_frame', 'add_caption', 'include_frame'], $variants[$first]['remaining']);
            $this->assertSame(['prepare_frame', 'add_caption'], $variants[$second]['remaining']);
            $draftItems = collect($this->getJson("/api/drafts/$first")->assertOk()->json('data.items'))->keyBy('id');
            $this->assertSame($variants[$first]['remaining'], $draftItems[$item->id]['remaining']);
            $this->assertContains('check_people', $draftItems[$deny->id]['remaining']);
            $this->patchJson("/api/drafts/$first/items/$deny->id", ['expected_version' => 1, 'pinned' => true])->assertOk()->assertJsonPath('data.included', false);
            $this->patchJson("/api/drafts/$first/items/$deny->id", ['expected_version' => 2, 'pinned' => true, 'included' => true])->assertUnprocessable();
            file_put_contents($path, str_repeat('x', strlen($bytes)));
            $this->patchJson("/api/drafts/$first/items/$item->id", ['expected_version' => 2, 'included' => true])->assertUnprocessable();
            $this->getJson('/api/drafts/'.$second)->assertOk()->assertJsonFragment(['technical_block' => 'DAMAGED_FILE']);
            $this->postJson($base, ['name' => 'Чужой', 'asset_ids' => [ImageAsset::factory()->create()->id]])->assertUnprocessable();
        } finally {
            File::deleteDirectory($root);
        }
    }
}
