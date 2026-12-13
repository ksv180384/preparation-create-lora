<?php

namespace Tests\Feature\Jobs;

use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class JobGraphTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_feed_describes_the_operation_and_counts_distinct_sources(): void
    {
        $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
        [$first, $second] = ImageAsset::factory()->for($collection)->count(2)->create()->all();
        $foreign = ImageAsset::factory()->create();
        $entry = fn (ImageAsset $asset): array => [
            'stage' => 'comfy_generate',
            'resource_class' => 'gpu',
            'inputs' => ['asset_id' => $asset->id, 'plan' => ['kind' => 'scene_removal']],
        ];
        $create = app(CreateJob::class);
        $single = $create->execute($collection->id, [$entry($first), $entry($first)]);
        $batch = $create->execute($collection->id, [$entry($first), $entry($second)]);
        $mismatch = $create->execute($collection->id, [$entry($foreign)]);
        $feed = $this->withSession(['owner_id' => config('studio.owner_id')])
            ->getJson('/api/jobs')->assertOk()->collect('data')->keyBy('id');

        $this->assertSame(1, $feed[$single->id]['file_count']);
        $this->assertSame($first->original_name, $feed[$single->id]['file_name']);
        $this->assertSame('scene_removal', $feed[$single->id]['generation_kind']);
        $this->assertSame(2, $feed[$batch->id]['file_count']);
        $this->assertNull($feed[$batch->id]['file_name']);
        $this->assertNull($feed[$mismatch->id]['file_name']);
    }

    public function test_fixed_graph_and_independent_image_version(): void
    {
        $asset = ImageAsset::factory()->create();
        $job = app(CreateJob::class)->execute($asset->collection_id, [['stage' => 'fixture', 'resource_class' => 'cpu', 'inputs' => ['asset_id' => $asset->id]]]);
        $item = JobItem::where('job_id', $job->id)->sole();
        $item->transition('running');
        $this->assertSame(1, $job->fresh()->total_items);
        $this->assertSame(1, $asset->fresh()->version);
        $this->expectException(ConflictHttpException::class);
        $item->transition('succeeded');
    }
}
