<?php

namespace Tests\Feature\Library;

use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Actions\AcceptImageAnalysis;
use App\Modules\Library\Actions\AnalyzeCollection;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class YoloeAnalysisTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_count_screen_reads_and_saves_only_the_selected_image(): void
    {
        $owner = config('studio.owner_id');
        $library = Collection::factory()->create(['owner_id' => $owner]);
        $asset = ImageAsset::factory()->for($library)->create();
        $path = '/api/images/'.$asset->id.'/person-count';
        $data = $this->withSession(['owner_id' => $owner])->getJson($path)->assertOk()
            ->assertJsonPath('data.person.corrected', false)->assertJsonPath('data.person.count', 1)->assertJsonPath('data.person.detected_count', null)->assertJsonPath('data.name', $asset->original_name)->json('data');
        $answer = ['expected_version' => $data['version'], 'corrected_person_count' => 1, 'reason' => 'На изображении один персонаж'];
        $this->postJson($path, $answer)->assertOk()->assertJsonPath('decision', 'single');
        $this->getJson($path)->assertOk()->assertJsonPath('data.person.count', 1)->assertJsonPath('data.person.corrected', true)->assertJsonPath('data.version', $data['version'] + 1);
        $this->postJson($path, $answer)->assertConflict();
        $foreign = ImageAsset::factory()->create();
        $this->getJson('/api/images/'.$foreign->id.'/person-count')->assertNotFound();
    }

    public function test_frame_search_tracks_only_this_image_and_reuses_the_batch_task(): void
    {
        $owner = config('studio.owner_id');
        $library = Collection::factory()->create(['owner_id' => $owner]);
        [$first, $second] = ImageAsset::factory()->count(2)->for($library)->create()->all();
        $worker = (string) Str::uuid();
        DB::table('studio_workers')->insert(['id' => $worker, 'stages' => '["cv_yoloe"]', 'last_seen_at' => now()]);
        $path = '/api/images/'.$first->id.'/analysis/yoloe';
        $this->withSession(['owner_id' => $owner])->getJson($path)->assertOk()->assertJsonPath('data.status', 'idle');
        $this->postJson($path)->assertOk()->assertJsonPath('data.status', 'queued');
        $this->postJson($path)->assertOk()->assertJsonPath('data.status', 'queued');
        $this->assertSame(1, JobItem::count());
        $this->getJson('/api/images/'.$second->id.'/analysis/yoloe')->assertOk()->assertJsonPath('data.status', 'idle');
        $batch = app(AnalyzeCollection::class)->queue($owner, $library->id, 'cv_yoloe');
        $this->assertSame(1, $batch['running']);
        $this->assertSame(1, $batch['queued']);
        $this->postJson('/api/images/'.$second->id.'/analysis/yoloe')->assertOk()->assertJsonPath('data.status', 'queued');
        $this->assertSame(2, JobItem::count());
        $other = Collection::factory()->create();
        $foreign = ImageAsset::factory()->for($other)->create();
        $this->getJson('/api/images/'.$foreign->id.'/analysis/yoloe')->assertNotFound();
    }

    public function test_3d_detection_keeps_weak_signals_for_review_and_deduplicates_instance_masks(): void
    {
        $owner = config('studio.owner_id');
        $collection = Collection::factory()->create(['owner_id' => $owner, 'image_kind' => '3D']);
        $asset = ImageAsset::factory()->for($collection)->create();
        $worker = (string) Str::uuid();
        DB::table('studio_workers')->insert(['id' => $worker, 'stages' => '["cv_yoloe","yoloe_mask"]', 'last_seen_at' => now()]);
        $analysis = app(AnalyzeCollection::class);
        $analysis->queue($owner, $collection->id, 'cv_people');
        $task = app(WorkQueue::class)->claim($worker, ['cv_yoloe']);
        $this->assertSame('cv_yoloe', $task['stage']);
        $hit = ['confidence' => 0.3, 'box' => [0.1, 0.2, 0.4, 0.8]];
        $result = ['ambiguous' => true, 'weak_count' => 1, 'count' => 1, 'confidence' => 0.3, 'state' => 'detected', 'backend' => 'cuda', 'boxes' => [$hit]];
        app(AcceptImageAnalysis::class)->execute($task['attempt_id'], $task['lease_token'], $result);
        $frame = $analysis->results($owner, $collection->id)['frames'][0];
        $this->assertSame('needs_review', $frame['person']['automatic']);
        $this->assertSame('unchecked', $frame['person']['decision']);
        $this->assertSame(1, $frame['person']['count']);
        $this->assertSame(1, $frame['person']['detected_count']);
        $this->assertSame(1, $analysis->queue($owner, $collection->id, 'cv_yoloe')['cached']);
        $this->withSession(['owner_id' => $owner])->getJson('/api/images/'.$asset->id.'/analysis/yoloe')->assertOk()
            ->assertJsonPath('data.status', 'succeeded')->assertJsonPath('data.boxes.0.box', $hit['box']);
        $path = '/api/images/'.$asset->id.'/analysis/yoloe-mask';
        $body = ['analysis_key' => $frame['cv_yoloe']['analysis_key'], 'instance' => 0];
        $this->withSession(['owner_id' => $owner])->postJson($path, [...$body, 'instance' => 1])->assertUnprocessable();
        $job = $this->postJson($path, $body)->assertAccepted()->json('job_id');
        $this->postJson($path, $body)->assertAccepted()->assertJsonPath('job_id', $job);
        $mask = JobItem::where('job_id', $job)->firstOrFail();
        $this->assertEquals($hit['box'], $mask->inputs['box']);
        $this->assertNull($asset->fresh()->active_protection_id);
    }
}
