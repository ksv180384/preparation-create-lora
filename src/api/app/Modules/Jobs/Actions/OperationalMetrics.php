<?php

namespace App\Modules\Jobs\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class OperationalMetrics
{
    /** Report aggregate counters and timings. Bodies, settings and filenames are private. */
    public function snapshot(): array
    {
        $now = CarbonImmutable::now('UTC');
        $queued = DB::table('job_items')->whereIn('status', ['queued', 'waiting_resource', 'retry_wait']);
        $pending = DB::table('outbox_events')->where('status', '!=', 'delivered');
        $attempts = DB::table('job_attempts');
        $age = static fn ($time) => $time === null
            ? null
            : max(0, $now->timestamp - CarbonImmutable::parse($time, 'UTC')->timestamp);

        $root = config('studio.storage_root');
        $free = is_dir($root) ? disk_free_space($root) : false;
        $total = is_dir($root) ? disk_total_space($root) : false;

        return [
            'schema_version' => 1,
            'checked_at' => $now->toIso8601String(),
            'database_ready' => true,
            'queue' => [
                'waiting' => (clone $queued)->count(),
                'oldest_seconds' => $age((clone $queued)->min('created_at')),
                'active' => (clone $attempts)->whereIn('status', ['running', 'publishing'])->count(),
                'retries_24h' => (clone $attempts)->where('number', '>', 1)->where('created_at', '>=', $now->subDay())->count(),
                'failures_24h' => (clone $attempts)
                    ->whereIn('status', ['failed', 'expired'])
                    ->where('updated_at', '>=', $now->subDay())
                    ->count(),
                'uncertain_slots' => DB::table('resource_leases')->where('state', 'uncertain')->count(),
                'unknown_generations' => DB::table('generation_runs')->where('state', 'external_unknown')->count(),
            ],
            'stage_latency_24h_last_1000' => (object) $this->stageLatency($now->subDay()),
            'outbox' => [
                'undelivered' => (clone $pending)->count(),
                'oldest_seconds' => $age((clone $pending)->min('created_at')),
                'needs_attention' => DB::table('outbox_events')->where('status', 'needs_attention')->count(),
            ],
            'disk' => [
                'free_bytes' => $free === false ? null : (int) $free,
                'total_bytes' => $total === false ? null : (int) $total,
                'low' => $free === false ? null : $free < config('studio.disk_warning_bytes'),
            ],
        ];
    }

    private function stageLatency(CarbonImmutable $since): array
    {
        $attempts = DB::table('job_attempts as a')
            ->join('job_items as i', 'i.id', '=', 'a.item_id')
            ->where('a.updated_at', '>=', $since)
            ->whereIn('a.status', ['succeeded', 'failed', 'expired', 'cancelled'])
            ->orderByDesc('a.updated_at')
            ->limit(1000)
            ->get(['a.created_at', 'a.updated_at', 'i.stage']);

        $latency = [];
        foreach ($attempts->groupBy('stage') as $stage => $rows) {
            $values = $rows->map(static function ($row) {
                $finished = CarbonImmutable::parse($row->updated_at)->timestamp;
                $started = CarbonImmutable::parse($row->created_at)->timestamp;

                return max(0, $finished - $started);
            })->sort()->values();
            $count = $values->count();
            $latency[$stage] = [
                'count' => $count,
                'p50_seconds' => $values[(int) ceil(0.50 * $count) - 1],
                'p95_seconds' => $values[(int) ceil(0.95 * $count) - 1],
            ];
        }

        return $latency;
    }
}
