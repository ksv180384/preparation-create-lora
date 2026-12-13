<?php

use App\Modules\Integrations\Actions\CleanComfySceneFiles;
use App\Modules\Integrations\Actions\DeleteSceneVariant;
use App\Modules\Integrations\Actions\ReconcileGeneration;
use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Jobs\Actions\CleanTemporaryData;
use App\Modules\Jobs\Actions\EndAttempt;
use App\Modules\Jobs\Actions\ReconcilePublications;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Library\Actions\DeleteImage;
use App\Modules\Library\Actions\PruneUnusedMask;
use App\Modules\Library\Actions\ScheduleImageOutputs;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Realtime\Actions\ListenForEvents;
use App\Modules\Realtime\Actions\PublishOutbox;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('studio:backup-state', function () {
    $this->line(json_encode(['active' => DB::table('job_attempts')->whereIn('status', ['running', 'publishing'])->count(), 'queued_local' => DB::table('jobs')->count(), 'uncertain' => DB::table('resource_leases')->where('state', 'uncertain')->count(), 'revisions' => DB::table('dataset_revisions')->whereNotNull('published_at')->count(), 'exports' => DB::table('exports')->where('status', 'ready')->count()], JSON_THROW_ON_ERROR));
});
Artisan::command('studio:backup-proof {nonce}', function () {
    $key = (string) config('app.key');
    if ($key === '') {
        throw new RuntimeException('Missing application key');
    }
    $this->line(hash_hmac('sha256', (string) $this->argument('nonce'), $key));
});

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function () {
    DB::transaction(function () {
        $now = app(WorkQueue::class)->lock();
        app(EndAttempt::class)->expire($now);
    });
})->name('studio:expire-attempts')->everyMinute();

Artisan::command('studio:reconcile', function () {
    $this->info((string) app(ReconcilePublications::class)->execute());
});
Schedule::command('studio:reconcile')->everyMinute()->withoutOverlapping(10);
Schedule::call(function () {
    foreach (DB::table('pending_image_deletions')->orderBy('asset_id')->pluck('asset_id') as $id) {
        app(DeleteImage::class)->finish($id);
    }
})->name('studio:finish-image-deletions')->everyMinute()->withoutOverlapping(5);

Schedule::call(function () {
    GenerationRun::whereNotNull('scene_asset_id')->where('state', 'discarded')->whereNotNull('artifact_id')->where('parameters->variant_deleted', true)
        ->eachById(fn ($run) => rescue(fn () => app(DeleteSceneVariant::class)->finish($run->id)));
})->name('studio:finish-variant-deletions')->everyMinute()->withoutOverlapping(5);

// A persistent stamp lets a missed midnight (03:00 Moscow) run on the next scheduler tick.
$dailyCleanup = static function (string $name, Closure $work): void {
    $stamp = 'studio:last-success:'.$name;
    Schedule::call(function () use ($work, $stamp) {
        $day = now('UTC')->toDateString();
        if (Cache::get($stamp) !== $day) {
            $work();
            Cache::forever($stamp, $day);
        }
    })->name($name)->everyMinute()->withoutOverlapping(60);
};

// One inaccessible file must not prevent the rest of the sweep or mark this day complete.
$sweep = static function (iterable $records, Closure $clean): void {
    $failure = null;
    foreach ($records as $record) {
        try {
            $clean($record);
        } catch (Throwable $e) {
            $failure ??= $e;
        }
    }
    if ($failure !== null) {
        throw $failure;
    }
};

$dailyCleanup('studio:prune-unused-masks', function () use ($sweep) {
    $masks = DB::table('mask_artifacts')->whereNotIn('id', DB::table('protection_revisions as r')->join('image_assets as i', 'i.active_protection_id', '=', 'r.id')->select('r.mask_artifact_id'));
    $sweep($masks->lazyById(), fn ($mask) => app(PruneUnusedMask::class)->execute($mask->id));
});

$dailyCleanup('studio:clean-comfy-scene-files', function () use ($sweep) {
    $runs = GenerationRun::whereIn('state', CleanComfySceneFiles::TERMINAL)->where('updated_at', '<', now()->subDay());
    $sweep($runs->lazyById(), fn ($run) => app(CleanComfySceneFiles::class)->execute($run));
});

Artisan::command('studio:listen-events', function (ListenForEvents $listener) {
    $listener->execute();
});

Artisan::command('studio:publish-events', function () {
    $this->info((string) app(PublishOutbox::class)->execute());
});
Schedule::command('studio:publish-events')->everyFiveSeconds()->withoutOverlapping(2);
$dailyCleanup('studio:clean-temporary-data', fn () => app(CleanTemporaryData::class)->execute(true));
Artisan::command('studio:cleanup {--apply}', function () {
    $this->line(json_encode(app(CleanTemporaryData::class)->execute((bool) $this->option('apply')), JSON_THROW_ON_ERROR));
});

Artisan::command('studio:retry-asset-events', function () {
    $count = DB::table('outbox_events')->where('status', 'needs_attention')->where('payload->type', 'asset.updated')
        ->where(fn ($q) => $q->where('payload->data->analysis', 'people')->orWhereNotNull('payload->data->protection_revision_id'))
        ->update(['status' => 'pending', 'attempt_count' => 0, 'delivery_token' => null, 'available_at' => now(), 'updated_at' => now()]);
    $this->info((string) $count);
});

Artisan::command('studio:prepare-images', function () {
    ImageAsset::whereExists(fn ($q) => $q->selectRaw('1')->from('import_items')->whereColumn('import_items.asset_id', 'image_assets.id'))->whereNotExists(fn ($q) => $q->selectRaw('1')->from('asset_outputs')->whereColumn('asset_outputs.asset_id', 'image_assets.id')->groupBy('asset_id')->havingRaw('count(*) >= 2'))->eachById(fn ($asset) => app(ScheduleImageOutputs::class)->execute($asset), 100);
});

Schedule::call(function () {
    foreach (GenerationRun::whereIn('state', ['external_unknown', 'cancel_pending'])->orderBy('updated_at')->limit(20)->get() as $run) {
        app(ReconcileGeneration::class)->check($run);
    }
})->name('studio:reconcile-generations')->everyMinute()->withoutOverlapping(5);
