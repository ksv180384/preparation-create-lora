<?php

namespace Tests\Feature\Jobs;

use App\Modules\Jobs\Actions\AcceptResult;
use App\Modules\Jobs\Actions\ControlJob;
use App\Modules\Jobs\Actions\PublishResult;
use App\Modules\Jobs\Actions\ReconcilePublications;
use App\Modules\Jobs\Models\JobAttempt;
use App\Support\Idempotency\IdempotencyConflict;
use App\Support\Storage\StudioStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PublicationTest extends TestCase
{
    use BuildsWork,RefreshDatabase;

    protected string $root;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->root = sys_get_temp_dir().'/pcl-publish-'.Str::uuid();
        config(['studio.storage_root' => $this->root]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    protected function sample(int $count = 1): array
    {
        $job = $this->job($count);
        $a = $this->claim();
        ob_start();
        imagepng(imagecreatetruecolor(1, 1));
        $png = ob_get_clean();
        $source = app(StudioStorage::class)->prepare('attempts', $a['attempt_id'].'/result.png');
        file_put_contents($source, $png);
        $data = ['input_fingerprint' => $a['input_fingerprint'], 'lease_token' => $a['lease_token'], 'filename' => 'result.png', 'sha256' => hash('sha256', $png), 'bytes' => strlen($png)];

        return [$job, $a, $source, $data];
    }

    private function overdue(string $receipt): void
    {
        DB::table('complete_receipts')->where('id', $receipt)->update(['created_at' => now()->subMinutes(6)]);
    }

    public function test_recovers_installed_file_after_database_rollback(): void
    {
        [$job,$a,$source,$data] = $this->sample();
        $id = app(AcceptResult::class)->execute($a['attempt_id'], 'stable', $data);
        DB::beginTransaction();
        app(PublishResult::class)->execute($id);
        DB::rollBack();
        unlink($source);
        $this->assertDatabaseCount('studio_artifacts', 0);
        $this->assertFileExists(app(StudioStorage::class)->path('artifacts', $id.'/result.png'));
        $this->overdue($id);
        $reconcile = app(ReconcilePublications::class);
        $this->assertSame(1, $reconcile->execute());
        $this->assertSame(0, $reconcile->execute());
        $this->withSession(['owner_id' => config('studio.owner_id')])->getJson('/api/jobs/'.$job->id)->assertOk()->assertJsonPath('data.counts.succeeded', 1)->assertJsonPath('data.terminal_items', 1);
    }

    public function test_invalid_copy_after_deadline_is_retryable_by_owner(): void
    {
        [$job,$a,$source,$data] = $this->sample();
        $id = app(AcceptResult::class)->execute($a['attempt_id'], 'stable', $data);
        file_put_contents($source, 'broken');
        $this->overdue($id);
        app(ReconcilePublications::class)->execute();
        $this->assertDatabaseHas('job_attempts', ['id' => $a['attempt_id'], 'failure_code' => 'PUBLICATION_DEADLINE']);
        $this->assertSame('failed', $job->fresh()->status);
        $this->assertDatabaseCount('studio_artifacts', 0);
    }

    public function test_expired_worker_cannot_submit(): void
    {
        [$job,$a,$source,$data] = $this->sample();
        JobAttempt::whereKey($a['attempt_id'])->update(['lease_expires_at' => now()->subMinute()]);
        try {
            app(AcceptResult::class)->execute($a['attempt_id'], 'stale', $data);
            $this->fail('expired');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->assertDatabaseCount('complete_receipts', 0);
    }

    public function test_cancellation_between_completion_and_publication_preserves_only_published_work(): void
    {
        [$job, $first, $file, $data] = $this->sample(3);
        $accept = app(AcceptResult::class);
        $publish = app(PublishResult::class);
        $published = $accept->execute($first['attempt_id'], 'first', $data);
        $publish->execute($published);

        $pending = $this->claim();
        $storage = app(StudioStorage::class);
        copy($file, $storage->prepare('attempts', $pending['attempt_id'].'/result.png'));
        $receipt = $accept->execute($pending['attempt_id'], 'pending', [
            ...$data,
            'lease_token' => $pending['lease_token'],
            'input_fingerprint' => $pending['input_fingerprint'],
        ]);
        $late = $this->claim();
        $control = app(ControlJob::class);
        $owner = config('studio.owner_id');
        $control->execute($owner, $job->id, 'pause');
        $control->execute($owner, $job->id, 'cancel');
        $publish->execute($receipt);

        try {
            $accept->execute($late['attempt_id'], 'late', [
                ...$data,
                'lease_token' => $late['lease_token'],
                'input_fingerprint' => $late['input_fingerprint'],
            ]);
            $this->fail('A cancelled attempt submitted new work.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->assertDatabaseCount('complete_receipts', 2);
        $this->assertDatabaseCount('studio_artifacts', 1);
        $this->assertFileDoesNotExist($storage->path('artifacts', $receipt.'/result.png'));
        $this->assertSame($data['sha256'], hash_file('sha256', $storage->path('artifacts', $published.'/result.png')));
        $this->assertSame('cancelled', $job->fresh()->status);
    }

    public function test_duplicate_completion_and_worker_isolation(): void
    {
        [$job,$a,$source,$data] = $this->sample();
        $accept = app(AcceptResult::class);
        $id = $accept->execute($a['attempt_id'], 'stable', $data);
        $this->assertSame($id, $accept->execute($a['attempt_id'], 'stable', $data));
        app(PublishResult::class)->execute($id);
        file_put_contents($source, 'stale worker');
        app(PublishResult::class)->execute($id);
        $this->assertSame('completed', $job->fresh()->status);
        $this->assertDatabaseCount('studio_artifacts', 1);
        $this->assertSame($data['sha256'], hash_file('sha256', app(StudioStorage::class)->path('artifacts', $id.'/result.png')));
        $this->expectException(IdempotencyConflict::class);
        $accept->execute($a['attempt_id'], 'stable', [...$data, 'bytes' => 1]);
    }
}
