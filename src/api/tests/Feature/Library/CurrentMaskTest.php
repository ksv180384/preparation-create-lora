<?php

namespace Tests\Feature\Library;

use App\Modules\Datasets\Actions\SaveCaption;
use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Datasets\Models\DatasetRevision;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Exports\Actions\BuildExport;
use App\Modules\Exports\Jobs\AssembleExport;
use App\Modules\Integrations\Actions\ComfyWorkflow;
use App\Modules\Integrations\Actions\CompleteLmRequest;
use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Jobs\Actions\AcceptResult;
use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Jobs\Actions\EndAttempt;
use App\Modules\Jobs\Actions\PublishResult;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Actions\DeleteImage;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\SourceFile;
use App\Support\Storage\StudioStorage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class CurrentMaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_trigger_applies_to_exported_txt_without_revising_confirmed_captions(): void
    {
        Queue::fake();
        $root = sys_get_temp_dir().'/pcl-trigger-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        $storage = app(StudioStorage::class);
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $this->getJson('/api/bootstrap')->assertOk();
        $texts = ['Portrait of a lexana fan.', 'A photo of LEXA.', 'Excluded frame'];
        $expected = [];
        try {
            $storage->prepare('exports', 'check');
            foreach ($texts as $index => $text) {
                $bytes = $this->png($index);
                $hash = hash('sha256', $bytes);
                $source = SourceFile::factory()->create(['sha256' => $hash, 'byte_size' => strlen($bytes), 'storage_key' => 'originals/'.$hash]);
                file_put_contents($storage->prepare('originals', $hash), $bytes);
                $asset = ImageAsset::factory()->for($collection)->create(['source_file_id' => $source->id]);
                $this->normalize($asset, $bytes);
                app(SaveCaption::class)->execute($asset, $asset->refresh()->version, $text);
                $expected[$asset->id] = ['lexa, Portrait of a lexana fan.', 'A photo of lexa.', null][$index];
            }
            $created = $this->postJson("/api/collections/$collection->id/drafts", ['name' => 'Test', 'asset_ids' => array_keys($expected)])
                ->assertCreated()->json('data');
            $draft = DatasetDraft::findOrFail($created['id']);
            $draft->items()->where('asset_id', array_key_last($expected))->update(['included' => false]);
            $path = "/api/drafts/$draft->id";
            $version = $draft->refresh()->version;
            $set = fn (?string $word, int $v) => $this->patchJson($path.'/trigger', ['trigger' => $word, 'expected_version' => $v]);
            $preflight = fn () => $this->postJson($path.'/preflight', ['expected_version' => $draft->refresh()->version, 'unsaved_edits' => false])
                ->assertOk()->assertJsonPath('data.ready', true)->json('data');
            $set('two words', $version)->assertUnprocessable();
            $set('lexa', $version)->assertOk()->assertJsonPath('data.version', $version + 1);
            $set('lexa', $version + 1)->assertOk()->assertJsonPath('data.version', $version + 1);
            $set('another', $version)->assertConflict();
            $this->getJson($path)->assertOk()->assertJsonPath('data.trigger', 'lexa');
            $result = $preflight();
            $rows = $result['snapshot']['items'];
            $this->assertCount(2, $rows);
            $revision = $this->postJson($path.'/publish', ['expected_version' => $draft->version, 'hash' => $result['hash'],
                'unsaved_edits' => false, 'confirmed_warnings' => $result['warnings']])->assertCreated()->json('data.id');
            $set(null, $draft->version)->assertOk()->assertJsonPath('data.trigger', null);
            $this->assertEqualsCanonicalizing(array_slice($texts, 0, 2), array_column($preflight()['snapshot']['items'], 'caption'));
            $exports = "/api/revisions/$revision/exports";
            $zip = $this->postJson($exports, ['format' => 'zip'])->assertAccepted()->assertJsonPath('data.status', 'pending')->json('data');
            $this->postJson($exports, ['format' => 'zip'])->assertJsonPath('data.id', $zip['id']);
            (new AssembleExport($zip['id']))->handle(app(BuildExport::class));
            $this->getJson('/api/exports/'.$zip['id'])->assertOk()->assertJsonPath('data.status', 'ready');
            $export = $this->postJson($exports)->assertAccepted()->assertJsonPath('data.id', $zip['source_export_id'])->json('data');
            $archive = new \ZipArchive;
            $this->assertTrue($archive->open($storage->path('exports', $zip['relative_path'])));
            foreach ($rows as $row) {
                $caption = $expected[$row['asset_id']];
                $this->assertSame($caption, file_get_contents($storage->path('exports', $export['relative_path'].'/'.$row['export_basename'].'.txt')));
                $this->assertSame(hash('sha256', $caption), $row['caption_sha256']);
                $this->assertSame($caption, $archive->getFromName($row['export_basename'].'.txt'));
                $this->assertSame($row['sha256'], hash('sha256', $archive->getFromName($row['export_basename'].'.png')));
            }
            $archive->close();
            $this->postJson($exports, ['format' => 'zip'])->assertJsonPath('data.id', $zip['id']);
            $this->postJson('/api/exports/'.$export['id'].'/zip')->assertJsonPath('data.id', $zip['id']);
            $this->assertDatabaseCount('caption_revisions', 3);
        } finally {
            File::deleteDirectory($root);
        }
    }

    private function png(int $x, int $size = 8): string
    {
        $image = imagecreatetruecolor($size, $size);
        imagesetpixel($image, $x, 0, 0xFFFFFF);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function normalize(ImageAsset $asset, string $png): void
    {
        app(CreateJob::class)->execute($asset->collection_id, [
            ['stage' => 'normalize', 'resource_class' => 'cpu', 'inputs' => ['asset_id' => $asset->id]],
        ]);
        $this->publish('normalize', $png);
    }

    private function publish(string $stage, string $png): string
    {
        $worker = (string) Str::uuid();
        DB::table('studio_workers')->insert(['id' => $worker, 'stages' => json_encode([$stage]), 'last_seen_at' => now()]);
        $work = app(WorkQueue::class)->claim($worker, [$stage]);
        $path = app(StudioStorage::class)->prepare('attempts', $work['attempt_id'].'/result.png');
        file_put_contents($path, $png);
        $receipt = app(AcceptResult::class)->execute($work['attempt_id'], 'test-normalize', [
            'lease_token' => $work['lease_token'],
            'input_fingerprint' => $work['input_fingerprint'],
            'filename' => 'result.png',
            'bytes' => strlen($png),
            'sha256' => hash('sha256', $png),
        ]);
        app(PublishResult::class)->execute($receipt);

        return $receipt;
    }

    private function publishRemoval(string $worker, string $png): string
    {
        $work = app(WorkQueue::class)->claim($worker, ['comfy_generate']);
        $this->assertSame('scene_removal', ((array) $work['inputs'])['plan']['kind']);
        foreach (['preparing', 'submitting', 'submitted', 'fetched'] as $state) {
            $this->postJson('/internal/attempts/'.$work['attempt_id'].'/generation-progress', ['lease_token' => $work['lease_token'], 'phase' => $state])->assertNoContent();
        }
        file_put_contents(app(StudioStorage::class)->prepare('attempts', $work['attempt_id'].'/result.png'), $png);
        $receipt = app(AcceptResult::class)->execute($work['attempt_id'], 'removal-result', [
            'lease_token' => $work['lease_token'], 'input_fingerprint' => $work['input_fingerprint'],
            'filename' => 'result.png', 'bytes' => strlen($png), 'sha256' => hash('sha256', $png),
        ]);
        app(PublishResult::class)->execute($receipt);

        return $receipt;
    }

    public function test_scene_removal_pins_the_visible_mask_and_publishes_a_source_sized_candidate_without_a_draft(): void
    {
        Queue::fake();
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $asset = ImageAsset::factory()->for($collection)->create();
        $root = sys_get_temp_dir().'/pcl-removal-'.Str::uuid();
        config(['studio.storage_root' => $root, 'studio.worker_token' => 'test-worker']);
        $this->getJson('/api/bootstrap')->assertOk();
        $path = "/api/images/$asset->id";
        try {
            $png = $this->png(0);
            $this->normalize($asset, $png);
            $normal = $this->getJson($path.'/protection')->json('normalized');
            $this->post($path.'/protection', [
                'mask' => UploadedFile::fake()->createWithContent('mask.png', $this->png(3)),
                'expected_version' => $asset->refresh()->version, 'margin' => 0.02, 'confirmed' => 1,
            ])->assertCreated();
            $body = ['normalized_id' => $normal, 'mask_revision_id' => $asset->refresh()->active_protection_id];
            $endpoint = $path.'/scene-removal';
            $history = $endpoint.'?'.http_build_query($body);
            $this->getJson($history)->assertOk()->assertExactJson(['data' => []]);
            $this->assertDatabaseCount('generation_runs', 0);
            $this->postJson($endpoint, [...$body, 'mask_revision_id' => (string) Str::uuid()])->assertConflict();
            $run = $this->postJson($endpoint, $body)->assertAccepted()->json('data');
            $this->deleteJson($endpoint.'/'.$run['id'])->assertConflict();
            $this->postJson($endpoint, $body)->assertJsonPath('data.id', $run['id']);
            $redraw = [...$body, 'redraw_from' => $run['id']];
            $this->postJson($endpoint, $redraw)->assertConflict();
            $this->assertSame($asset->id, $run['scene_asset_id']);
            $this->assertNull($run['draft_item_id']);
            $worker = (string) Str::uuid();
            DB::table('studio_workers')->insert(['id' => $worker, 'stages' => '["comfy_generate"]', 'last_seen_at' => now()]);
            $this->withToken('test-worker');
            $receipt = $this->publishRemoval($worker, $png);
            $this->getJson('/api/generation-runs/'.$run['id'])->assertOk()->assertJsonPath('data.state', 'candidate_ready')->assertJsonPath('data.artifact_id', $receipt);
            $this->get("/api/media/$receipt")->assertOk();
            $this->postJson($endpoint, $body)->assertJsonPath('data.artifact_id', $receipt);
            $variant = $this->postJson($endpoint, $redraw)->assertAccepted()->json('data');
            $this->assertNotSame($run['id'], $variant['id']);
            $this->assertNotSame($run['seed'], $variant['seed']);
            $inputs = JobItem::where('job_id', $variant['job_id'])->sole()->inputs;
            $this->assertSame($variant['seed'], $inputs['seed']);
            $this->assertSame(JobItem::where('job_id', $run['job_id'])->sole()->inputs['plan'], $inputs['plan']);
            $this->postJson($endpoint, $redraw)->assertJsonPath('data.id', $variant['id']);
            $this->postJson($endpoint, $body)->assertJsonPath('data.id', $variant['id']);
            $this->assertDatabaseCount('generation_runs', 2);
            $first = ['id' => $run['id'], 'artifact_id' => $receipt, 'saved_asset_id' => null];
            $this->getJson($history)->assertOk()->assertExactJson(['data' => [$first]]);
            $this->postJson('/api/generation-runs/'.$variant['id'].'/cancel')->assertOk();
            $this->postJson($endpoint, $body)->assertJsonPath('data.artifact_id', $receipt);
            $second = $this->postJson($endpoint, $redraw)->assertAccepted()->json('data.id');
            $secondArtifact = $this->publishRemoval($worker, $this->png(2));
            $source = SourceFile::factory()->create(['sha256' => hash('sha256', $png)]);
            $copy = ImageAsset::factory()->for($collection)->create(['source_file_id' => $source->id]);
            $this->getJson($history)->assertOk()->assertExactJson(['data' => [
                [...$first, 'saved_asset_id' => $copy->id],
                ['id' => $second, 'artifact_id' => $secondArtifact, 'saved_asset_id' => null],
            ]]);
            foreach (array_keys($body) as $key) {
                $this->getJson($endpoint.'?'.http_build_query([...$body, $key => (string) Str::uuid()]))->assertOk()->assertExactJson(['data' => []]);
            }
            $this->deleteJson("/api/images/$copy->id/scene-removal/".$run['id'])->assertNotFound();
            $storage = app(StudioStorage::class);
            $sourcePath = $storage->prepare('originals', substr($source->storage_key, strlen('originals/')));
            file_put_contents($sourcePath, $png);
            $attempt = DB::table('complete_receipts')->where('id', $receipt)->value('attempt_id');
            $this->assertFileDoesNotExist($storage->path('attempts', $attempt.'/result.png'));
            foreach (['input', 'output'] as $area) {
                mkdir("$root/comfy/$area/studio", 0770, true);
                config(["studio.comfy_studio_$area" => "$root/comfy/$area/studio"]);
            }
            $input = "$root/comfy/input/studio/".$run['id'].'.png';
            $output = "$root/comfy/output/studio/".$run['id'].'_00001_.png';
            $similar = "$root/comfy/output/studio/".$run['id'].'_00001_user_edit_.png';
            $otherOutput = "$root/comfy/output/studio/{$second}_00001_.png";
            foreach ([$input, $output, $similar, $otherOutput] as $file) {
                file_put_contents($file, $png);
            }
            // A variant produced by an older worker can still have both temporary PNGs on disk.
            foreach (['comfy.png', 'result.png'] as $name) {
                file_put_contents($storage->prepare('attempts', $attempt.'/'.$name), $png);
            }
            $delete = $endpoint.'/'.$run['id'];
            $this->deleteJson($delete)->assertNoContent();
            $this->deleteJson($delete)->assertNoContent();
            $this->assertFileDoesNotExist($storage->path('artifacts', $receipt.'/result.png'));
            $this->assertFileDoesNotExist($storage->path('attempts', $attempt.'/result.png'));
            $this->assertFileDoesNotExist($storage->path('attempts', $attempt.'/comfy.png'));
            $this->assertFileDoesNotExist($input);
            $this->assertFileDoesNotExist($output);
            $this->assertFileExists($similar);
            $this->assertFileExists($otherOutput);
            $this->assertSame($png, file_get_contents($sourcePath));
            $this->get("/api/media/$receipt")->assertNotFound();
            $this->get("/api/media/$secondArtifact")->assertOk();
            $this->getJson($history)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second);
            $this->deleteJson($endpoint.'/'.$second)->assertNoContent();
            $this->postJson($endpoint, [...$body, 'on_open' => true])->assertNoContent();
            $this->getJson($history)->assertOk()->assertJsonCount(0, 'data');
            $this->get($path.'/protection/mask')->assertOk();
            $last = $this->postJson($endpoint, $body)->assertAccepted()->assertJsonPath('data.state', 'queued')->json('data.id');
            $lastRaw = "$root/comfy/output/studio/{$last}_00001_.png";
            file_put_contents($lastRaw, $png);
            $this->publishRemoval($worker, $this->png(6));
            $this->assertFileDoesNotExist($lastRaw);
            $maskPath = $storage->path('artifacts', $inputs['mask_key']);
            $this->postJson($path.'/protection', ['clear' => 1, 'margin' => 0, 'expected_version' => $asset->refresh()->version])->assertCreated();
            $this->assertFileExists($maskPath);
            $this->deleteJson($endpoint.'/'.$last)->assertNoContent();
            $this->assertFileDoesNotExist($maskPath);
            $this->getJson($path.'/prepared-frames')->assertJsonCount(0, 'data');
            $this->assertDatabaseCount('draft_items', 0);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_prepared_frames_keep_the_original_geometry_after_the_draft_is_reframed(): void
    {
        Queue::fake();
        $owner = config('studio.owner_id');
        $collection = Collection::factory()->create(['owner_id' => $owner]);
        $asset = ImageAsset::factory()->for($collection)->create();
        $other = ImageAsset::factory()->for($collection)->create();
        $root = sys_get_temp_dir().'/pcl-prepared-frames-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        $path = "/api/images/$asset->id/prepared-frames";
        $this->withSession(['owner_id' => $owner]);
        try {
            $this->normalize($asset, $this->png(0));
            $draft = DatasetDraft::create(['collection_id' => $collection->id, 'name' => 'Frames', 'settings_snapshot' => []]);
            $item = $draft->items()->create(['collection_id' => $collection->id, 'asset_id' => $asset->id]);
            $plan = ['kind' => 'crop_scale', 'source' => [8, 8], 'canvas' => [4, 4], 'crop_px' => [1, 0, 6, 6]];
            $spec = ['plan' => $plan];
            app(CreateJob::class)->execute($collection->id, [['stage' => 'transform', 'resource_class' => 'cpu', 'inputs' => ['asset_id' => $asset->id, 'draft_item_id' => $item->id, 'transform' => $spec]]]);
            $this->getJson($path)->assertOk()->assertJsonCount(0, 'data');
            $artifact = $this->publish('transform', $this->png(1));
            $item->update(['transform_spec' => ['plan' => [...$plan, 'frame_rect' => [0, 0, 8, 8]]]]);
            $this->getJson($path)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.artifact', $artifact)
                ->assertJsonPath('data.0.name', 'Frames')->assertJsonPath('data.0.rect', [1, 0, 6, 6])->assertJsonPath('data.0.target', [4, 4]);
            $this->getJson("/api/images/$other->id/prepared-frames")->assertOk()->assertJsonCount(0, 'data');
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_composer_reuses_a_specific_historical_image_and_caption_and_discards_only_its_variant(): void
    {
        Queue::fake();
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $bytes = $this->png(0);
        $hash = hash('sha256', $bytes);
        $source = SourceFile::factory()->create(['sha256' => $hash, 'byte_size' => strlen($bytes), 'storage_key' => 'originals/'.$hash]);
        $asset = ImageAsset::factory()->for($collection)->create(['original_name' => 'a.jpg', 'source_file_id' => $source->id]);
        $plain = ImageAsset::factory()->for($collection)->create(['original_name' => 'b.jpg']);
        $root = sys_get_temp_dir().'/pcl-compose-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        $this->getJson('/api/bootstrap')->assertOk();
        $path = "/api/collections/$collection->id";
        $ids = [$asset->id, $plain->id];
        $header = fn () => ['Idempotency-Key' => (string) Str::uuid()];
        try {
            $this->normalize($asset, $this->png(0));
            $caption = app(SaveCaption::class);
            $caption->execute($asset, $asset->refresh()->version, 'Original before crop');
            $plainCaption = $caption->execute($plain, $plain->refresh()->version, 'Original without variants');
            $draft = DatasetDraft::create(['collection_id' => $collection->id, 'name' => 'Prepared', 'settings_snapshot' => []]);
            $spec = ['confirmed' => true, 'plan' => ['kind' => 'crop_scale', 'canvas' => [8, 8], 'source' => [8, 8],
                'crop_px' => [0, 0, 8, 8], 'retained' => [8, 8], 'protection_revision_id' => null]];
            $item = $draft->items()->create(['collection_id' => $collection->id, 'asset_id' => $asset->id, 'transform_spec' => $spec]);
            $render = function (int $pixel) use ($collection, $asset, $item, $spec) {
                app(CreateJob::class)->execute($collection->id, [['stage' => 'transform', 'resource_class' => 'cpu',
                    'inputs' => ['asset_id' => $asset->id, 'draft_item_id' => $item->id, 'transform' => $spec]]]);

                return $this->publish('transform', $this->png($pixel));
            };
            $first = $render(1);
            $firstCaption = $caption->execute($item, $item->refresh()->version, 'First crop');
            $unused = $render(2);
            $latest = $render(3);
            $caption->execute($item, $item->refresh()->version, 'Third crop');
            $options = $this->postJson($path.'/draft-options', ['asset_ids' => $ids])->assertOk()
                ->assertJsonCount(3, 'data.0.variants')->assertJsonCount(0, 'data.1.variants')->json('data.0.variants');
            $captions = array_column($options, 'caption', 'artifact');
            $this->assertSame('First crop', $captions[$first]);
            $this->assertSame('', $captions[$unused]);
            $this->assertSame('Third crop', $captions[$latest]);
            $this->assertSame($latest, $item->refresh()->artifact_id);

            $body = ['name' => 'Selection', 'asset_ids' => $ids, 'frames' => [
                ['asset_id' => $asset->id, 'artifact' => $first], ['asset_id' => $plain->id, 'artifact' => null],
            ]];
            $bad = $body;
            $bad['frames'][1]['artifact'] = $first;
            $this->postJson($path.'/drafts', $bad, $header())->assertConflict();
            $this->assertDatabaseCount('dataset_drafts', 1);
            $idempotency = $header();
            $created = $this->postJson($path.'/drafts', $body, $idempotency)->assertCreated()->json('data.id');
            $this->postJson($path.'/drafts', $body, $idempotency)->assertCreated()->assertJsonPath('data.id', $created);
            $copied = DraftItem::where('draft_id', $created)->where('asset_id', $asset->id)->sole();
            $this->assertEquals($spec, $copied->transform_spec);
            $this->assertSame('geometry_verified', $copied->qa_state);
            $this->assertSame($first, $copied->artifact_id);
            $this->assertSame($firstCaption->id, $copied->active_caption_id);
            $this->assertSame(hash('sha256', $this->png(1)), $copied->caption_image_sha256);
            $this->assertSame('confirmed', $copied->caption_review_state);
            $this->assertDatabaseHas('draft_items', ['draft_id' => $created, 'asset_id' => $plain->id, 'artifact_id' => null, 'active_caption_id' => $plainCaption->id]);
            $this->deleteJson("/api/images/$plain->id/prepared-frames/$unused")->assertNotFound();
            $file = fn ($id) => app(StudioStorage::class)->path('artifacts', DB::table('studio_artifacts')->where('id', $id)->value('storage_key'));
            $delete = "/api/images/$asset->id/prepared-frames";
            $this->deleteJson("$delete/$unused")->assertOk()->assertJsonPath('data.retained', false);
            $this->assertFileDoesNotExist($file($unused));
            $this->deleteJson("$delete/$unused")->assertOk();
            $this->deleteJson("$delete/$first")->assertOk()->assertJsonPath('data.retained', true);
            $this->assertFileExists($file($first));
            $this->getJson($delete)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.artifact', $latest);
            $this->postJson($path.'/draft-options', ['asset_ids' => $ids])->assertOk()->assertJsonCount(1, 'data.0.variants');
            $this->postJson($path.'/drafts', $body, $header())->assertConflict();
            $this->assertDatabaseCount('dataset_drafts', 2);

            $target = $this->postJson($path.'/drafts', ['name' => 'Training', 'asset_ids' => [$plain->id]])->assertCreated()->json('data.id');
            $append = "/api/drafts/$target/items";
            $frame = ['frame' => ['asset_id' => $asset->id, 'artifact' => $latest]];
            $this->postJson($append, $frame)->assertUnprocessable();
            $this->postJson($path.'/drafts', ['name' => 'Blocked', 'asset_ids' => [$asset->id], 'require_included' => true])->assertUnprocessable();
            $this->assertDatabaseCount('dataset_drafts', 3);
            file_put_contents(app(StudioStorage::class)->prepare('originals', $hash), $bytes);
            $key = $header();
            $member = $this->postJson($append, $frame, $key)->assertCreated()->assertJsonPath('data.included', true)
                ->assertJsonPath('data.artifact_id', $latest)->json('data');
            $this->postJson($append, $frame, $key)->assertCreated()->assertJsonPath('data.id', $member['id']);
            $this->postJson($append, $frame, $header())->assertConflict();
            $list = $path.'/drafts?asset_id='.$asset->id;
            $getMember = fn () => collect($this->getJson($list)->assertOk()->json('data'))->firstWhere('id', $target)['items'][0];
            $this->assertSame('Third crop', $getMember()['caption']);
            $membership = $append.'/'.$member['id'];
            $this->patchJson($membership, ['included' => false, 'expected_version' => $member['version']])->assertOk();
            $this->assertFalse($getMember()['included']);
            $this->patchJson($membership, ['included' => true, 'expected_version' => $member['version']])->assertConflict();
            $this->patchJson($membership, ['included' => true, 'expected_version' => $getMember()['version']])
                ->assertOk()->assertJsonPath('data.artifact_id', $latest);
            $this->assertSame('Third crop', $getMember()['caption']);
            $this->assertSame(2, DraftItem::where('draft_id', $target)->count());
            $foreign = ImageAsset::factory()->create();
            $this->postJson($append, ['frame' => ['asset_id' => $foreign->id, 'artifact' => null]])->assertUnprocessable();
            $this->getJson($path.'/drafts?asset_id='.$foreign->id)->assertNotFound();
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_composer_accepts_a_candidate_only_on_request_and_reuses_the_review(): void
    {
        Queue::fake();
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $asset = ImageAsset::factory()->for($collection)->create();
        $root = sys_get_temp_dir().'/pcl-compose-outpaint-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        $this->getJson('/api/bootstrap')->assertOk();
        try {
            $this->normalize($asset, $this->png(0));
            $this->post("/api/images/$asset->id/protection", [
                'mask' => UploadedFile::fake()->createWithContent('mask.png', $this->png(3)),
                'expected_version' => $asset->refresh()->version, 'margin' => 0.02, 'confirmed' => 1,
            ])->assertCreated();
            $plan = ['key' => hash('sha256', 'plan'), 'kind' => 'canvas', 'canvas' => [8, 8], 'protection_revision_id' => $asset->refresh()->active_protection_id, 'generated_area_ratio' => 0.125];
            $run = (string) Str::uuid();
            $draft = DatasetDraft::create(['collection_id' => $collection->id, 'name' => 'Outpaint', 'settings_snapshot' => []]);
            $item = $draft->items()->create(['collection_id' => $collection->id, 'asset_id' => $asset->id,
                'transform_spec' => ['plan' => $plan, 'confirmed' => true, 'generation_run_id' => $run]]);
            $item->protection_revision_id = $plan['protection_revision_id'];
            $item->save();
            $job = app(CreateJob::class)->execute($collection->id, [['stage' => 'comfy_generate', 'resource_class' => 'gpu',
                'inputs' => ['asset_id' => $asset->id, 'draft_item_id' => $item->id, 'run_id' => $run, 'plan' => $plan]]]);
            $png = $this->png(1);
            GenerationRun::create(['id' => $run, 'collection_id' => $collection->id, 'draft_item_id' => $item->id, 'job_id' => $job->id, 'state' => 'fetched',
                'base_url' => 'http://localhost', 'workflow_revision' => 'fixture', 'workflow_hash' => hash('sha256', 'workflow'), 'plan_key' => $plan['key'], 'seed' => 42,
                'model_versions' => [], 'parameters' => ['qa_report' => ['algorithm' => 'fixture', 'sha256' => hash('sha256', $png), 'checks' => array_fill(0, 4, true), 'signals' => []]]]);
            $image = $this->publish('comfy_generate', $png);
            $destinations = "/api/images/$asset->id/frame-drafts";
            $quality = "/api/collections/$collection->id/quality";
            $this->getJson($quality)->assertOk()->assertJsonPath('data.pending_generation_reviews', 1)
                ->assertJsonPath('data.pending_outpaints.0.item', $item->id)
                ->assertJsonPath('data.pending_outpaints.0.draft', $draft->id);
            $this->getJson($destinations)->assertOk()
                ->assertJsonPath('data.drafts.0.saved_outpaint', ['artifact' => $image, 'state' => 'candidate_ready']);
            $this->getJson("/api/drafts/$draft->id/items/$item->id/outpaint")->assertOk()
                ->assertJsonPath('data.item_version', $item->refresh()->version)
                ->assertJsonPath('data.artifact_id', $image);
            $caption = app(SaveCaption::class)->execute($item, $item->refresh()->version, 'After outpaint');
            $path = "/api/collections/$collection->id";
            $this->postJson($path.'/draft-options', ['asset_ids' => [$asset->id]])->assertOk()
                ->assertJsonPath('data.0.variants.0.status', 'candidate')->assertJsonPath('data.0.variants.0.caption', $caption->text);
            $create = fn (bool $accept) => $this->postJson($path.'/drafts', ['name' => 'With outpaint', 'asset_ids' => [$asset->id],
                'frames' => [['asset_id' => $asset->id, 'artifact' => $image, 'accept_candidate' => $accept]]], ['Idempotency-Key' => (string) Str::uuid()]);
            $create(false)->assertConflict();
            $this->getJson($path.'/draft-options')->assertOk()->assertJsonCount(0, 'data');
            $this->assertDatabaseCount('generation_reviews', 0);
            $created = $create(true)->assertCreated()->json('data.id');
            $copied = DraftItem::where('draft_id', $created)->sole();
            $this->assertSame($caption->id, $copied->active_caption_id);
            $this->assertSame('outpaint_accepted', $copied->qa_state);
            $this->getJson($quality)->assertOk()->assertJsonPath('data.generated_assets', 1)
                ->assertJsonPath('data.pending_generation_reviews', 0)->assertJsonPath('data.pending_outpaints', []);
            $this->getJson($destinations)->assertOk()->assertJsonCount(2, 'data.drafts')
                ->assertJsonPath('data.drafts.0.saved_outpaint', ['artifact' => $image, 'state' => 'accepted'])
                ->assertJsonPath('data.drafts.1.saved_outpaint', ['artifact' => $image, 'state' => 'accepted']);
            $this->assertSame($image, $copied->artifact_id);
            $this->assertSame($item->refresh()->transform_spec['outpaint'], $copied->transform_spec['outpaint']);
            $this->postJson($path.'/draft-options', ['asset_ids' => [$asset->id]])->assertOk()->assertJsonPath('data.0.variants.0.status', 'ready');
            $create(false)->assertCreated();
            $this->assertDatabaseCount('generation_reviews', 1);
            $this->getJson($path.'/draft-options')->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonCount(1, 'data.0.variants')->assertJsonPath('data.0.variants.0.caption_revision_id', $caption->id);
            $different = app(SaveCaption::class)->execute($copied, $copied->refresh()->version, 'Different saved description');
            $this->getJson($path.'/draft-options')->assertOk()->assertJsonCount(2, 'data.0.variants');
            $fromSingle = fn (string $revision) => $this->postJson($path.'/drafts', ['name' => 'Training',
                'profile_id' => 'flux3-image-klein', 'asset_ids' => [$asset->id], 'frames' => [['asset_id' => $asset->id,
                    'artifact' => $image, 'source_item_id' => $item->id, 'caption_revision_id' => $revision]]]);
            $fromSingle($different->id)->assertConflict();
            $training = $fromSingle($caption->id)->assertCreated()->assertJsonPath('data.profile_id', 'flux3-image-klein')->json('data.id');
            $this->assertDatabaseHas('draft_items', ['draft_id' => $training, 'asset_id' => $asset->id, 'artifact_id' => $image,
                'active_caption_id' => $caption->id, 'caption_review_state' => 'confirmed', 'qa_state' => 'outpaint_accepted']);
            $this->assertDatabaseCount('generation_reviews', 1);

            // Legacy background runs have a draft target and can already be accepted at cleanup time.
            foreach (['input', 'output'] as $area) {
                mkdir("$root/comfy/$area", 0770, true);
                config(["studio.comfy_studio_$area" => "$root/comfy/$area"]);
            }
            $input = "$root/comfy/input/$run.png";
            $output = "$root/comfy/output/{$run}_00001_.png";
            $unknown = "$root/comfy/input/".Str::uuid().'.png';
            foreach ([$input, $output, $unknown] as $file) {
                file_put_contents($file, $png);
            }
            $clean = fn () => $this->artisan('schedule:test', ['--name' => 'studio:clean-comfy-scene-files'])->assertSuccessful();
            $record = GenerationRun::findOrFail($run);
            $record->update(['external_id' => $run]);
            $clean();
            $this->assertFileExists($input);
            $this->travel(2)->days();
            $artifact = app(StudioStorage::class)->path('artifacts', "$image/result.png");
            rename($artifact, "$root/held.png");
            $clean();
            $this->assertFileExists($output);
            rename("$root/held.png", $artifact);
            $clean();
            $this->assertFileExists($input);
            $this->travelTo(now('UTC')->addDays(3)->setTime(12, 37));
            $this->assertTrue(app(Schedule::class)->dueEvents(app())->contains(fn ($event) => $event->description === 'studio:clean-comfy-scene-files'));
            $clean();
            $this->assertFileDoesNotExist($input);
            $this->assertFileDoesNotExist($output);
            $this->assertFileExists($unknown);
            $this->assertFileExists($artifact);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_caption_uses_prepared_image_and_only_changed_content_requires_review(): void
    {
        Queue::fake();
        $owner = config('studio.owner_id');
        $collection = Collection::factory()->create(['owner_id' => $owner]);
        $asset = ImageAsset::factory()->for($collection)->create();
        $root = sys_get_temp_dir().'/pcl-prepared-caption-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        $path = "/api/images/$asset->id";
        $header = fn () => ['Idempotency-Key' => (string) Str::uuid()];
        try {
            $this->normalize($asset, $this->png(0));
            $draft = DatasetDraft::create(['collection_id' => $collection->id, 'name' => 'Prepared', 'settings_snapshot' => []]);
            $item = $draft->items()->create(['collection_id' => $collection->id, 'asset_id' => $asset->id, 'transform_spec' => ['crop' => [0, 0, 0.5, 1]]]);
            $render = function (int $pixel) use ($asset, $item) {
                app(CreateJob::class)->execute($asset->collection_id, [['stage' => 'transform', 'resource_class' => 'cpu',
                    'inputs' => ['asset_id' => $asset->id, 'draft_item_id' => $item->id, 'transform' => $item->transform_spec]]]);

                return $this->publish('transform', $this->png($pixel));
            };
            $prepared = $render(1);
            $this->withSession(['owner_id' => $owner])->putJson('/api/integrations/lm-studio', [
                'expected_version' => 0, 'base_url' => 'http://localhost:1234/v1', 'model' => 'fixture',
            ])->assertOk();
            $selection = ['frame_item_id' => $item->id, 'frame_artifact_id' => $prepared];
            $options = ['language' => 'en', 'goal' => 'character', 'detail' => 'short', 'frame_crop_version' => 0] + $selection;
            $this->postJson($path.'/generate-caption', [...$options, 'frame_artifact_id' => (string) Str::uuid()], $header())->assertUnprocessable();
            $job = $this->postJson($path.'/generate-caption', $options, $header())->assertAccepted()->json('data.id');
            $inputs = JobItem::where('job_id', $job)->sole()->inputs;
            $this->assertSame($prepared, $inputs['artifact_id']);
            $this->assertNull($inputs['frame_crop']);
            $worker = (string) Str::uuid();
            DB::table('studio_workers')->insert(['id' => $worker, 'stages' => '["lm_caption"]', 'last_seen_at' => now()]);
            $claim = app(WorkQueue::class)->claim($worker, ['lm_caption']);
            app(CompleteLmRequest::class)->execute($claim['attempt_id'], $claim['lease_token'], [
                'caption' => 'Prepared scene', 'actual_model' => 'fixture',
            ], 'fixture response');
            $this->postJson($path.'/caption/apply', ['job_id' => $job, 'expected_version' => $asset->refresh()->version], $header())->assertOk();
            $this->assertSame(hash('sha256', $this->png(1)), $item->refresh()->caption_image_sha256);
            $this->assertSame('confirmed', $item->caption_review_state);
            $this->assertNotSame($prepared, $render(1));
            $this->assertSame('confirmed', $item->refresh()->caption_review_state);
            $this->travel(2)->seconds();
            $next = $render(2);
            $this->assertSame('stale', $item->refresh()->caption_review_state);
            $this->postJson($path.'/caption/apply', ['job_id' => $job, 'expected_version' => $asset->refresh()->version], $header())->assertUnprocessable();
            $migration = require database_path('migrations/2026_12_02_180923_add_caption_image_sha256_to_draft_items.php');
            $migration->down();
            $migration->up();
            $this->assertSame('stale', $item->refresh()->caption_review_state);
            $this->travel(2)->seconds();
            $this->patchJson($path.'/caption', ['text' => 'New scene', 'expected_version' => $asset->refresh()->version,
                'frame_item_id' => $item->id, 'frame_artifact_id' => $next])->assertOk();
            $this->assertSame('confirmed', $item->refresh()->caption_review_state);
            $migration->down();
            $migration->up();
            $this->assertSame('confirmed', $item->refresh()->caption_review_state);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_newer_gallery_description_follows_the_matching_prepared_image_across_drafts(): void
    {
        Queue::fake();
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $asset = ImageAsset::factory()->for($collection)->create();
        $root = sys_get_temp_dir().'/pcl-inherited-caption-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        $this->getJson('/api/bootstrap')->assertOk();
        try {
            $this->normalize($asset, $this->png(0));
            $save = app(SaveCaption::class);
            $original = $save->execute($asset, $asset->refresh()->version, 'Before outpaint');
            $rect = [0, -2, 8, 8];
            $plan = ['frame_rect' => $rect, 'canvas' => [8, 8]];
            $frame = function (array $plan) use ($collection, $asset, $original) {
                $draft = DatasetDraft::create(['collection_id' => $collection->id, 'name' => 'Variant', 'settings_snapshot' => []]);
                $item = $draft->items()->create(['collection_id' => $collection->id, 'asset_id' => $asset->id, 'transform_spec' => ['plan' => $plan]]);
                $item->active_caption_id = $original->id;
                $item->save();

                return $item;
            };
            $render = function (DraftItem $item, int $pixel) use ($asset) {
                app(CreateJob::class)->execute($asset->collection_id, [['stage' => 'transform', 'resource_class' => 'cpu',
                    'inputs' => ['asset_id' => $asset->id, 'draft_item_id' => $item->id, 'transform' => $item->transform_spec]]]);

                return $this->publish('transform', $this->png($pixel));
            };
            $first = $frame($plan);
            $second = $frame(['frame_rect' => [0, 0, 8, 8], 'canvas' => [8, 8]]);
            $edited = $frame($plan);
            $result = $render($first, 1);
            $render($second, 2);
            $render($edited, 1);
            $own = $save->execute($edited, $edited->refresh()->version, 'Draft-specific text');
            $this->travel(2)->seconds();
            $legacy = CaptionRevision::create(['asset_id' => $asset->id, 'text' => 'After outpaint', 'source' => 'generated',
                'based_on_version' => $asset->version, 'model_metadata' => [
                    'image_sha256' => hash('sha256', $this->png(0)), 'frame_crop' => ['rect' => $rect, 'target' => [8, 8]],
                ]]);
            $asset->base_caption_revision_id = $legacy->id;
            $asset->save();
            $backfill = require database_path('migrations/2026_12_02_184051_sync_newer_source_captions_to_matching_draft_items.php');
            $backfill->up();
            $version = $first->refresh()->version;
            $backfill->up();
            $this->assertSame($version, $first->refresh()->version);
            $this->assertSame($legacy->id, $first->active_caption_id);
            $this->assertSame('confirmed', $first->caption_review_state);
            $this->assertSame($original->id, $second->refresh()->active_caption_id);
            $this->assertSame('stale', $second->caption_review_state);
            $this->assertSame($own->id, $edited->refresh()->active_caption_id);

            $twin = $frame($plan);
            $render($twin, 1);
            $this->assertSame($legacy->id, $twin->refresh()->active_caption_id);
            $latest = $save->execute($asset, $asset->refresh()->version, 'Updated description', modelMetadata: [
                'frame_item_id' => $first->id, 'frame_artifact_id' => $result,
            ]);
            $this->assertSame($latest->id, $twin->refresh()->active_caption_id);
            $this->assertSame('confirmed', $twin->caption_review_state);
            $this->assertSame($own->id, $edited->refresh()->active_caption_id);
            $this->assertSame($original->id, $second->refresh()->active_caption_id);
            $gallery = "/api/collections/$collection->id/images";
            $this->getJson($gallery.'?caption=needs_review')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $asset->id);
            $this->getJson($gallery.'/ids?caption=needs_review')->assertOk()->assertJsonCount(1, 'data');
            $render($second, 1);
            $this->assertSame($latest->id, $second->refresh()->active_caption_id);
            $this->assertSame('confirmed', $second->caption_review_state);
            $this->getJson($gallery.'?caption=needs_review')->assertJsonPath('meta.total', 0);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_source_caption_uses_saved_crop_and_requires_application_to_the_same_frame(): void
    {
        Queue::fake();
        $owner = config('studio.owner_id');
        $asset = ImageAsset::factory()->for(Collection::factory()->create(['owner_id' => $owner]))->create();
        $root = sys_get_temp_dir().'/pcl-caption-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        $path = "/api/images/$asset->id";
        $headers = fn () => ['Idempotency-Key' => (string) Str::uuid()];
        try {
            $this->normalize($asset, $this->png(2));
            $this->withSession(['owner_id' => $owner])->putJson('/api/integrations/lm-studio', [
                'expected_version' => 0, 'base_url' => 'http://localhost:1234/v1', 'model' => 'fixture',
            ])->assertOk();
            $initialVersion = $this->getJson($path.'/caption')->assertJsonPath('data.caption_revision_id', null)->json('data.version');
            $options = ['language' => 'en', 'goal' => 'character', 'detail' => 'short', 'frame_crop_version' => 0];
            $full = $this->postJson($path.'/generate-caption', $options, $headers())->assertAccepted()->json('data.id');
            $this->assertNull(JobItem::where('job_id', $full)->sole()->inputs['frame_crop']);

            $worker = (string) Str::uuid();
            DB::table('studio_workers')->insert(['id' => $worker, 'stages' => '["lm_caption"]', 'last_seen_at' => now()]);
            $complete = function (string $expectedJob) use ($worker): void {
                $claim = app(WorkQueue::class)->claim($worker, ['lm_caption']);
                $this->assertSame($expectedJob, $claim['correlation_id']);
                app(CompleteLmRequest::class)->execute($claim['attempt_id'], $claim['lease_token'], [
                    'caption' => 'Generated text', 'actual_model' => 'fixture',
                ], 'fixture response');
            };
            $complete($full);
            $this->post($path.'/protection', [
                'mask' => UploadedFile::fake()->createWithContent('mask.png', $this->png(2)),
                'expected_version' => $initialVersion,
                'margin' => 0.02,
            ])->assertCreated();
            $emptyCaption = ['job_id' => $full, 'expected_version' => $initialVersion, 'expected_caption_revision_id' => null];
            $firstRevision = $this->postJson($path.'/caption/apply', $emptyCaption, $headers())
                ->assertOk()->assertJsonPath('data.version', $initialVersion + 2)->json('data.caption_revision_id');
            $this->assertNotNull($firstRevision);
            $manual = $this->patchJson($path.'/caption', ['text' => 'Manual text', 'expected_version' => $asset->refresh()->version])
                ->assertOk()->json('data.caption_revision_id');
            $this->postJson($path.'/caption/apply', $emptyCaption, $headers())->assertConflict();
            $this->postJson($path.'/caption/apply', [...$emptyCaption, 'expected_caption_revision_id' => $firstRevision], $headers())->assertConflict();

            $crop = ['expected_version' => 0, 'rect' => [-2, 1, 8, 4], 'target' => [4, 2]];
            $this->putJson($path.'/frame-crop', $crop)->assertOk();
            $this->postJson($path.'/generate-caption', $options, $headers())->assertConflict();
            $job = $this->postJson($path.'/generate-caption', [...$options, 'frame_crop_version' => 1], $headers())->assertAccepted()->json('data.id');
            $this->assertSame($crop['rect'], JobItem::where('job_id', $job)->sole()->inputs['frame_crop']['rect']);
            $complete($job);
            $this->getJson("/api/lm-requests/$job")->assertOk()->assertJsonPath('data.result.disposition', 'suggestion');
            $version = $this->getJson($path.'/caption')->assertJsonPath('data.text', 'Manual text')
                ->assertJsonPath('data.caption_revision_id', $manual)->json('data.version');
            $this->postJson($path.'/caption/apply', ['job_id' => $full, 'expected_version' => $version, 'expected_caption_revision_id' => $manual], $headers())->assertUnprocessable();
            $body = ['job_id' => $job, 'expected_version' => $version];
            $this->postJson($path.'/caption/apply', [...$body, 'expected_version' => $version - 1], $headers())->assertConflict();
            $other = ImageAsset::factory()->for($asset->collection)->create();
            $this->postJson("/api/images/$other->id/caption/apply", [...$body, 'expected_version' => $other->refresh()->version], $headers())->assertNotFound();
            $this->postJson($path.'/caption/apply', $body, $headers())->assertOk()->assertJsonPath('data.source', 'generated');
            $this->getJson($path.'/caption')->assertJsonPath('data.text', 'Generated text');
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_only_current_mask_is_readable_after_replacement(): void
    {
        Queue::fake();
        $owner = config('studio.owner_id');
        $asset = ImageAsset::factory()->for(Collection::factory()->create(['owner_id' => $owner]))->create();
        $root = sys_get_temp_dir().'/pcl-mask-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        $path = "/api/images/$asset->id/protection";
        try {
            $this->normalize($asset, $this->png(0));
            $this->withSession(['owner_id' => $owner])->getJson($path)->assertOk()->assertJsonPath('mask', null);
            $this->get($path.'/mask')->assertNotFound();
            $save = fn (int $x) => $this->post($path, [
                'mask' => UploadedFile::fake()->createWithContent('mask.png', $this->png($x)),
                'expected_version' => $asset->refresh()->version,
                'margin' => 0.02,
            ])->assertCreated()->json('data.id');
            $old = $save(0);
            $oldMaskPath = app(StudioStorage::class)->path('artifacts', DB::table('mask_artifacts')->join('protection_revisions', 'mask_artifact_id', '=', 'mask_artifacts.id')
                ->where('protection_revisions.id', $old)->value('storage_key'));
            $this->assertFileExists($oldMaskPath);
            $current = $save(4);
            $this->assertFileDoesNotExist($oldMaskPath);
            $this->assertSame($old, $save(0));
            $this->assertFileExists($oldMaskPath);
            $this->assertSame($current, $save(4));
            $this->assertNotSame($old, $current);
            $this->assertSame($current, $save(4));
            $this->getJson($path)->assertOk()->assertJsonPath('mask.id', $current)
                ->assertJsonMissingPath('revisions')->assertJsonMissingPath('mask.parent_revision_id');
            $this->get($path.'/mask?current='.$current)->assertOk()->assertHeader('Content-Type', 'image/png');
            $this->getJson($path.'/mask?current='.$old)->assertConflict();
            $this->getJson($path.'/'.$old.'/mask')->assertNotFound();
            $this->postJson($path, ['clear' => 1, 'margin' => 0.02, 'expected_version' => $asset->refresh()->version])
                ->assertCreated()->assertJsonPath('data', null);
            $this->getJson($path)->assertOk()->assertJsonPath('mask', null);
            $this->get($path.'/mask')->assertNotFound();
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_shared_mask_remains_on_disk_while_another_image_or_frozen_snapshot_uses_it(): void
    {
        Queue::fake();
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $assets = ImageAsset::factory()->count(2)->for($collection)->create();
        $root = sys_get_temp_dir().'/pcl-shared-mask-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        $this->getJson('/api/bootstrap')->assertOk();
        try {
            foreach ($assets as $asset) {
                $this->normalize($asset, $this->png(0));
                $this->post("/api/images/$asset->id/protection", [
                    'mask' => UploadedFile::fake()->createWithContent('mask.png', $this->png(5)),
                    'margin' => 0, 'expected_version' => $asset->refresh()->version,
                ])->assertCreated();
            }
            $maskPath = app(StudioStorage::class)->path('artifacts', DB::table('mask_artifacts')->sole()->storage_key);
            $first = $assets[0];
            $second = $assets[1];
            $clear = fn ($asset) => $this->postJson("/api/images/$asset->id/protection", ['clear' => 1, 'margin' => 0, 'expected_version' => $asset->refresh()->version])->assertCreated();
            $clear($first);
            $this->assertFileExists($maskPath);
            $draft = DatasetDraft::create(['collection_id' => $collection->id, 'name' => 'Frozen mask', 'settings_snapshot' => []]);
            DatasetRevision::create([
                'collection_id' => $collection->id, 'draft_id' => $draft->id, 'draft_version' => 1, 'revision_number' => 1,
                'frozen_settings' => ['items' => [['protection_revision_id' => $second->refresh()->active_protection_id]]],
                'manifest_hash' => hash('sha256', 'frozen mask'),
            ]);
            $clear($second);
            $this->assertFileExists($maskPath);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_workspace_crop_can_be_selected_while_creating_the_first_draft(): void
    {
        Queue::fake();
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        $asset = ImageAsset::factory()->for($collection)->create();
        $root = sys_get_temp_dir().'/pcl-workspace-choice-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        $path = "/api/images/$asset->id";
        $drafts = "/api/collections/$collection->id";
        $ids = ['asset_ids' => [$asset->id]];
        $preview = fn () => $this->postJson($drafts.'/draft-options', $ids)->assertOk()->json('data.0.workspace_crop');
        $create = fn ($key, $headers) => $this->postJson($drafts.'/drafts', ['name' => 'Обучение', ...$ids,
            'frames' => [['asset_id' => $asset->id, 'artifact' => null, 'workspace_crop_key' => $key]]], $headers);
        $this->getJson('/api/bootstrap')->assertOk();
        try {
            $this->normalize($asset, $this->png(0));
            $crop = ['rect' => [0, 0, 4, 4], 'target' => [4, 4], 'expected_version' => 0];
            $this->putJson($path.'/frame-crop', $crop)->assertOk();
            $this->assertSame('MISSING_MASK', $preview()['reason']);
            $revision = $this->post($path.'/protection', ['mask' => UploadedFile::fake()->createWithContent('mask.png', $this->png(3)),
                'expected_version' => $asset->refresh()->version, 'margin' => 0.02, 'model' => 'auto', 'model_version' => '1', 'confidence' => 0.85])->assertCreated()->json('data.id');
            $row = $this->postJson($drafts.'/draft-options', $ids)->assertOk()->json('data.0');
            $this->assertSame('CONFIRM_MASK', $row['workspace_crop']['reason']);
            $review = $row['mask_review'];
            $this->assertSame($revision, $review['revision']);
            $this->assertSame([8, 8], $review['source']);
            $this->postJson($path.'/protection/confirm', [...$review, 'normalized' => (string) Str::uuid()])->assertConflict();
            $this->postJson($path.'/protection/confirm', [...$review, 'revision' => (string) Str::uuid()])->assertConflict();
            $this->postJson($path.'/protection/confirm', $review)->assertNoContent();
            $version = $asset->refresh()->version;
            $this->postJson($path.'/protection/confirm', $review)->assertNoContent();
            $this->assertSame($version, $asset->refresh()->version);
            $this->getJson($path.'/protection')->assertOk()->assertJsonPath('mask.id', $revision)->assertJsonPath('mask.review_state', 'confirmed');
            $this->getJson($path.'/frame-drafts')->assertOk()->assertJsonPath('data.review_state', 'confirmed');
            $this->postJson($drafts.'/draft-options', $ids)->assertOk()->assertJsonPath('data.0.mask_review', null);
            $this->assertDatabaseCount('mask_artifacts', 1);
            $this->assertDatabaseCount('protection_revisions', 1);
            $adjusted = $preview();
            $this->assertTrue($adjusted['adjusted']);
            $this->assertSame([1, 0, 4, 4], $adjusted['frame']['rect']);
            $this->assertSame($crop['rect'], $asset->refresh()->frame_crop['rect']);
            $this->assertDatabaseCount('dataset_drafts', 0);

            $headers = ['Idempotency-Key' => (string) Str::uuid()];
            $this->putJson($path.'/frame-crop', [...$crop, 'rect' => [-1, 0, 8, 8], 'expected_version' => 1])->assertOk();
            $this->assertSame('NEEDS_OUTPAINT', $preview()['reason']);
            $create($adjusted['key'], $headers)->assertConflict();
            $this->assertDatabaseCount('dataset_drafts', 0);
            $this->assertSame(0, JobItem::where('stage', 'transform')->count());

            $this->putJson($path.'/frame-crop', [...$crop, 'rect' => [0, 0, 8, 8], 'target' => [8, 8], 'expected_version' => 2])->assertOk();
            $current = $preview();
            $this->assertFalse($current['adjusted']);
            $caption = app(SaveCaption::class)->execute(
                $asset,
                $asset->refresh()->version,
                'Описание по рамке',
                'generated',
                modelMetadata: ['frame_crop' => $current['frame']],
            );
            $draftId = $create($current['key'], $headers)->assertCreated()->json('data.id');
            $create($current['key'], $headers)->assertCreated()->assertJsonPath('data.id', $draftId);
            $this->assertDatabaseCount('dataset_drafts', 1);
            $item = DraftItem::where('draft_id', $draftId)->sole();
            $this->assertSame($current['frame']['rect'], $item->transform_spec['plan']['crop_px']);
            $this->assertSame(1, JobItem::where('stage', 'transform')->count());
            $image = $this->publish('transform', $this->png(2));
            $this->assertSame($image, $item->refresh()->artifact_id);
            $this->assertSame($caption->id, $item->active_caption_id);
            $this->assertSame('confirmed', $item->caption_review_state);
            $this->postJson($drafts.'/draft-options', $ids)->assertOk()->assertJsonPath('data.0.variants.0.matches_workspace', true);

            $this->putJson($path.'/frame-crop', [...$crop, 'expected_version' => 3])->assertOk();
            $shifted = $preview();
            $draftId = $create($shifted['key'], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');
            $item = DraftItem::where('draft_id', $draftId)->sole();
            $this->assertSame([1, 0, 4, 4], $item->transform_spec['plan']['crop_px']);
            $shiftedImage = $this->publish('transform', $this->png(2, 4));
            $this->assertSame('geometry_verified', $item->refresh()->qa_state);
            $this->assertSame('stale', $item->caption_review_state);
            $this->assertSame($crop['rect'], $asset->refresh()->frame_crop['rect']);
            $variants = $this->postJson($drafts.'/draft-options', $ids)->assertOk()->json('data.0.variants');
            $this->assertTrue(collect($variants)->firstWhere('artifact', $shiftedImage)['matches_adjusted_crop']);
            $newRevision = $this->post($path.'/protection', ['mask' => UploadedFile::fake()->createWithContent('mask.png', $this->png(4)),
                'expected_version' => $asset->refresh()->version, 'margin' => 0.02, 'model' => 'auto', 'model_version' => '1', 'confidence' => 0.85])->assertCreated()->json('data.id');
            $this->postJson($path.'/protection/confirm', $review)->assertConflict();
            $this->postJson($drafts.'/draft-options', $ids)->assertOk()->assertJsonPath('data.0.mask_review.revision', $newRevision);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_source_crop_survives_reopen_and_concurrent_mask_saves(): void
    {
        Queue::fake();
        $owner = config('studio.owner_id');
        $asset = ImageAsset::factory()->for(Collection::factory()->create(['owner_id' => $owner]))->create();
        $root = sys_get_temp_dir().'/pcl-frame-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        $path = "/api/images/$asset->id";
        try {
            $this->normalize($asset, $this->png(0));
            $data = ['rect' => [1, 2, 6, 3], 'target' => [4, 2], 'expected_version' => 0];
            $this->withSession(['owner_id' => $owner])->putJson($path.'/frame-crop', $data)
                ->assertOk()->assertJsonPath('data.version', 1);
            $this->putJson($path.'/frame-crop', $data)->assertOk()->assertJsonPath('data.version', 1);
            $this->post($path.'/protection', [
                'mask' => UploadedFile::fake()->createWithContent('mask.png', $this->png(3)),
                'expected_version' => $asset->refresh()->version, 'margin' => 0.02, 'confirmed' => 1,
            ])->assertCreated();
            $this->getJson($path.'/protection')->assertOk()->assertJsonPath('crop.rect', $data['rect'])
                ->assertJsonPath('crop.target', [4, 2])->assertJsonPath('crop_version', 1);
            $this->getJson("/api/collections/$asset->collection_id/images")->assertOk()
                ->assertJsonPath('data.0.frame_crop.rect', $data['rect'])->assertJsonPath('data.0.frame_crop.source', [8, 8]);
            $this->putJson($path.'/frame-crop', [...$data, 'rect' => [0, 0, 6, 3]])->assertConflict();
            $this->putJson($path.'/frame-crop', [...$data, 'rect' => [8, 0, 6, 3]])->assertUnprocessable();
            $this->putJson($path.'/frame-crop', [...$data, 'rect' => [1, 2, 4, 3]])->assertUnprocessable();
            $extended = ['rect' => [-1, 0, 8, 8], 'target' => [8, 8], 'expected_version' => 1];
            $this->putJson($path.'/frame-crop', $extended)->assertOk()->assertJsonPath('data.version', 2);
            $this->getJson("/api/collections/$asset->collection_id/images")->assertJsonPath('data.0.frame_crop.rect', $extended['rect']);
            $foreign = ImageAsset::factory()->for(Collection::factory()->create())->create();
            $this->putJson("/api/images/$foreign->id/frame-crop", $data)->assertNotFound();
            $this->assertDatabaseCount('draft_items', 0);

            $request = ['frame_rect' => $extended['rect'], 'targets' => [[8, 8]], 'expected_version' => $asset->refresh()->version];
            $this->postJson($path.'/geometry-plan', [...$request, 'frame_rect' => [-1, -1, 8, 8]])->assertOk()
                ->assertJsonPath('data.options.1.reason', 'PROTECTED_EDGE');
            $opt = $this->postJson($path.'/geometry-plan', $request)->assertOk()
                ->assertJsonPath('data.options.1.kind', 'canvas')->assertJsonPath('data.options.1.retained', [7, 8])
                ->assertJsonPath('data.options.1.offset', [1, 0])->json('data.options.1');
            $headers = ['Idempotency-Key' => (string) Str::uuid()];
            $body = $request + ['key' => $opt['key'], 'confirmed' => true];
            $this->postJson($path.'/geometry-plan/confirm', [...$body, 'frame_rect' => [-2, 0, 8, 8]], $headers)->assertUnprocessable();
            $saved = $this->postJson($path.'/geometry-plan/confirm', $body, ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->json('data');
            $run = $this->postJson('/api/drafts/'.$saved['draft_id'].'/items/'.$saved['item_id'].'/outpaint', [
                'seed' => 42, 'plan_key' => $opt['key'], 'expected_version' => $saved['version'],
            ], ['Idempotency-Key' => (string) Str::uuid()])->assertAccepted()->json('data');
            $inputs = JobItem::where('job_id', $run['job_id'])->sole()->inputs;
            $this->assertSame(ComfyWorkflow::ID, $inputs['workflow_revision']);
            $this->assertSame(ComfyWorkflow::GRAPH_SHA, $inputs['workflow_hash']);
            $this->assertSame('flux-2-klein-9b-fp8.safetensors', $run['model_versions']['checkpoint']);
            $this->assertSame('Flux2Scheduler', $run['parameters']['scheduler']);
            $this->assertSame(4, $run['parameters']['steps']);
            $this->assertSame([0, 0, 7, 8], $inputs['plan']['crop_px']);
            $this->assertSame($extended['rect'], $inputs['plan']['frame_rect']);
            $worker = (string) Str::uuid();
            DB::table('studio_workers')->insert(['id' => $worker, 'stages' => '["comfy_generate"]', 'last_seen_at' => now()]);
            $work = app(WorkQueue::class)->claim($worker, ['comfy_generate']);
            config(['studio.worker_token' => 'test-worker']);
            $this->withToken('test-worker');
            $progress = '/internal/attempts/'.$work['attempt_id'].'/generation-progress';
            $phase = ['lease_token' => $work['lease_token']];
            $this->postJson($progress, $phase + ['phase' => 'preparing', 'runtime' => '0.47.0'])->assertNoContent();
            $this->getJson('/api/generation-runs/'.$run['id'])->assertOk()->assertJsonPath('data.model_versions.runtime', '0.47.0');
            foreach (['submitting', 'submitted'] as $state) {
                $this->postJson($progress, $phase + ['phase' => $state])->assertNoContent();
            }
            $composition = ['source_sha256' => $inputs['source_sha256'], 'crop_px' => [0, 0, 7, 8], 'offset' => [1, 0], 'retained' => [7, 8]];
            $this->postJson($progress, $phase + ['phase' => 'fetched', 'composition' => [...$composition, 'crop_px' => [1, 0, 7, 8]]])->assertUnprocessable();
            $this->postJson($progress, $phase + ['phase' => 'fetched', 'composition' => $composition])->assertNoContent();

            $maskFile = app(StudioStorage::class)->path('artifacts', DB::table('mask_artifacts')->sole()->storage_key);
            $normalFile = app(StudioStorage::class)->path('artifacts', DB::table('studio_artifacts')->sole()->storage_key);
            $this->patchJson($path.'/caption', ['text' => 'Test caption', 'expected_version' => $asset->refresh()->version])->assertOk();
            $shared = ImageAsset::factory()->for(Collection::factory()->create())->create(['source_file_id' => $asset->source_file_id]);
            $this->deleteJson($path.'/permanent', ['expected_version' => $asset->refresh()->version])->assertUnprocessable();
            $this->deleteJson($path.'/permanent', ['expected_version' => $asset->version, 'confirmed' => true])->assertAccepted();
            $this->getJson("/api/collections/$asset->collection_id/images?state=trash")->assertJsonPath('meta.total', 0);
            $this->postJson($path.'/restore', ['expected_version' => $asset->refresh()->version])->assertNotFound();
            app(EndAttempt::class)->fail($work['attempt_id'], $work['lease_token'], 'COMFY_REMOTE_FAILED', false);
            $this->assertTrue(app(DeleteImage::class)->finish($asset->id));
            foreach (['caption_revisions', 'draft_items', 'dataset_drafts', 'generation_runs', 'protection_revisions', 'mask_artifacts', 'studio_artifacts', 'job_items', 'pending_image_deletions'] as $table) {
                $this->assertDatabaseCount($table, 0);
            }
            $this->assertFileDoesNotExist($maskFile);
            $this->assertFileDoesNotExist($normalFile);
            $this->assertDatabaseMissing('image_assets', ['id' => $asset->id]);
            $this->assertDatabaseHas('source_files', ['id' => $shared->source_file_id]);
        } finally {
            File::deleteDirectory($root);
        }
    }
}
