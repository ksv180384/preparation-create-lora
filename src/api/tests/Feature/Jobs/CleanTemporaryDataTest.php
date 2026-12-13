<?php

namespace Tests\Feature\Jobs;

use App\Modules\Jobs\Actions\CleanTemporaryData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class CleanTemporaryDataTest extends TestCase
{
    use BuildsWork,RefreshDatabase;

    public function test_preview_and_apply_keep_active_files_revisions_and_pending_events(): void
    {
        $root = sys_get_temp_dir().'/pcl-retention-'.Str::uuid();
        config(['studio.storage_root' => $root]);
        mkdir($root);
        try {
            $this->job(2);
            $one = $this->claim()['attempt_id'];
            $active = $this->claim()['attempt_id'];
            DB::table('job_attempts')->where('id', $one)->update(['status' => 'succeeded', 'updated_at' => now()->subDays(10)]);
            DB::table('resource_leases')->where('attempt_id', $one)->update(['state' => 'free', 'attempt_id' => null]);
            foreach (['attempts/'.$one.'/result.png', 'attempts/'.$active.'/result.png', 'artifacts/revision/result.png', 'originals/source.png'] as $name) {
                mkdir(dirname($root.'/'.$name), 0770, true);
                file_put_contents($root.'/'.$name, 'test');
                touch($root.'/'.$name, time() - 864000);
            }
            $event = DB::table('outbox_events')->first()->id;
            DB::table('outbox_events')->where('id', $event)->update(['status' => 'delivered', 'published_at' => now()->subDays(10)]);
            DB::table('cache')->insert(['key' => 'expired-test', 'value' => 'test', 'expiration' => time() - 60]);
            $pending = DB::table('outbox_events')->where('status', 'pending')->count();
            $action = app(CleanTemporaryData::class);
            $preview = $action->execute();
            $this->assertSame(1, $preview['attempt_files']);
            $this->assertSame(4, $preview['bytes']);
            $this->assertFileExists($root.'/attempts/'.$one.'/result.png');
            $action->execute(true, $preview['hash']);
            $this->assertFileDoesNotExist($root.'/attempts/'.$one.'/result.png');
            foreach (['attempts/'.$active.'/result.png', 'artifacts/revision/result.png', 'originals/source.png'] as $name) {
                $this->assertFileExists($root.'/'.$name);
            }
            $this->assertSame($pending, DB::table('outbox_events')->where('status', 'pending')->count());
            $this->assertFalse(DB::table('outbox_events')->where('id', $event)->exists());
            $this->assertFalse(DB::table('cache')->where('key', 'expired-test')->exists());
        } finally {
            File::deleteDirectory($root);
        }
    }
}
