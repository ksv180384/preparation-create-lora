<?php

namespace Tests\Feature;

use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class UntrackedComfyFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_viewed_untracked_pngs_can_be_removed(): void
    {
        Queue::fake();
        $root = sys_get_temp_dir().'/pcl-untracked-'.Str::uuid();
        $id = (string) Str::uuid();
        $other = (string) Str::uuid();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6neYAAAAASUVORK5CYII=');
        $base = '/api/maintenance/comfy-files';
        try {
            foreach (['input', 'output'] as $area) {
                mkdir("$root/$area", 0770, true);
                config(["studio.comfy_studio_$area" => "$root/$area"]);
            }
            $source = "$root/input/$id.png";
            $result = "$root/output/{$id}_00001_.png";
            file_put_contents($source, $png);
            file_put_contents($result, $png);
            file_put_contents("$root/input/user.png", $png);
            file_put_contents("$root/input/$other.png", 'plain text');
            symlink($source, "$root/output/{$other}_00001_.png");
            $this->getJson('/api/bootstrap')->assertOk();
            $list = $this->getJson($base)->assertOk()->assertJsonCount(2, 'data')->json('data');
            [$input, $output] = $list;
            $this->assertSame(['input', 'output'], [$input['area'], $output['area']]);
            $this->assertSame(1, $input['width']);
            $inputUrl = "$base/input/$id.png?revision=".$input['revision'];
            $outputUrl = "$base/output/{$id}_00001_.png?revision=".$output['revision'];
            $this->get($inputUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
            file_put_contents($source, $png.'updated');
            $this->deleteJson($inputUrl)->assertConflict();
            $this->deleteJson($outputUrl)->assertNoContent();
            $this->assertFileDoesNotExist($result);
            $this->assertFileExists($source);
            $this->assertFileExists("$root/input/user.png");
            $this->deleteJson("$base/output/{$other}_00001_.png?revision=".$input['revision'])->assertNotFound();
            $refreshed = $this->getJson($base)->assertJsonCount(1, 'data')->json('data.0.revision');

            $collection = Collection::factory()->create(['owner_id' => config('studio.owner_id')]);
            $asset = ImageAsset::factory()->for($collection)->create();
            $job = app(CreateJob::class)->execute($collection->id, [['stage' => 'thumbnail', 'resource_class' => 'cpu', 'inputs' => ['asset_id' => $asset->id]]]);
            GenerationRun::create(['id' => $other, 'external_id' => $id, 'collection_id' => $collection->id, 'scene_asset_id' => $asset->id,
                'job_id' => $job->id, 'state' => 'queued', 'base_url' => 'http://localhost', 'workflow_revision' => 'fixture',
                'workflow_hash' => hash('sha256', 'workflow'), 'plan_key' => hash('sha256', 'plan'), 'seed' => 1, 'parameters' => [], 'model_versions' => []]);
            $this->getJson($base)->assertOk()->assertJsonCount(0, 'data');
            $this->deleteJson("$base/input/$id.png?revision=$refreshed")->assertConflict();
            $this->assertFileExists($source);
        } finally {
            File::deleteDirectory($root);
        }
    }
}
