<?php

namespace App\Modules\Jobs\Actions;

use App\Support\Storage\StudioStorage;
use App\Support\UserFacingHttpException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class CleanTemporaryData
{
    public function execute(bool $apply = false, ?string $expected = null): array
    {
        return DB::transaction(function () use ($apply, $expected) {
            app(WorkQueue::class)->lock();
            $cutoff = now()->subDays(max(1, (int) config('studio.attempt_retention_days')));
            $attempts = DB::table('job_attempts')->whereIn('status', ['succeeded', 'failed', 'expired', 'cancelled'])->where('updated_at', '<', $cutoff)
                ->whereNotIn('id', DB::table('resource_leases')->whereNotNull('attempt_id')->select('attempt_id'))
                ->whereNotIn('id', DB::table('generation_runs')->whereIn('state', ['external_unknown', 'cancel_pending', 'recovering'])->whereNotNull('attempt_id')->select('attempt_id'))->orderBy('id')->pluck('id');
            $files = [];
            foreach ($attempts as $attempt) {
                foreach (['result.png', 'comfy.png'] as $name) {
                    $key = $attempt.'/'.$name;
                    try {
                        $path = app(StudioStorage::class)->path('attempts', $key);
                    } catch (InvalidArgumentException) {
                        continue;
                    }
                    clearstatcache(true, $path);
                    $stat = @lstat($path);
                    if ($stat && ($stat['mode'] & 0170000) === 0100000 && $stat['nlink'] === 1 && $stat['mtime'] < $cutoff->timestamp) {
                        $files[$key] = [$stat['size'], $stat['dev'], $stat['ino'], $stat['mtime']];
                    }
                }
            }
            $events = $this->events()->orderBy('id')->pluck('id')->all();
            $cache = DB::table('cache')->where('expiration', '<=', now()->timestamp)->orderBy('key')->pluck('expiration', 'key')->all();
            $digest = hash('sha256', json_encode([$files, $events, $cache], JSON_THROW_ON_ERROR));
            $report = [
                'hash' => $digest,
                'attempt_files' => count($files),
                'bytes' => array_sum(array_column($files, 0)),
                'delivered_events' => count($events),
                'expired_cache' => count($cache),
                'applied' => $apply,
            ];
            if (! $apply) {
                return $report;
            }
            if ($expected !== null) {
                throw_unless(hash_equals($expected, $digest), UserFacingHttpException::class, 409, 'Состав изменился. Обновите предпросмотр.');
            }
            foreach ($files as $key => $identity) {
                $path = app(StudioStorage::class)->path('attempts', $key);
                clearstatcache(true, $path);
                $stat = lstat($path);
                if (! $stat || $stat['nlink'] !== 1 || [$stat['size'], $stat['dev'], $stat['ino'], $stat['mtime']] !== $identity || ! unlink($path)) {
                    throw new RuntimeException('Temporary file changed during cleanup');
                }
                $dir = dirname($path);
                if (scandir($dir) === ['.', '..']) {
                    rmdir($dir);
                }
            }
            foreach (array_chunk($events, 500) as $ids) {
                $this->events()->whereIn('id', $ids)->delete();
            }
            foreach ($cache as $key => $expiration) {
                DB::table('cache')->where('key', $key)->where('expiration', $expiration)->delete();
            }

            return $report;
        });
    }

    public function events(): Builder
    {
        return DB::table('outbox_events')->where('status', 'delivered')->where('published_at', '<', now()->subDays(max(1, (int) config('studio.outbox_retention_days'))));
    }
}
