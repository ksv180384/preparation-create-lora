<?php

namespace App\Modules\Realtime\Actions;

use App\Modules\Jobs\Models\Job;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class RecordEvent
{
    public function job(Job $job, int $completed): void
    {
        $type = match ($job->status) {
            'completed','completed_with_errors' => 'job.completed','failed' => 'job.failed',default => 'job.updated'
        };
        $this->execute($type, 'job', $job->id, $job->version, $job->collection_id, ['status' => $job->status, 'completed_items' => $completed, 'total_items' => $job->total_items]);
    }

    public function execute(string $type, string $aggregate, string $id, int $version, string $collection, array $data): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('A domain event requires a transaction');
        }
        $event = (string) Str::uuid();
        $now = now();
        $payload = [
            'schema_version' => 1,
            'event_id' => $event,
            'type' => $type,
            'aggregate_type' => $aggregate,
            'aggregate_id' => $id,
            'aggregate_version' => $version,
            'collection_id' => $collection,
            'occurred_at' => $now->toISOString(),
            'correlation_id' => request()->attributes->get('correlation_id') ?? $id,
            'data' => (object) $data,
        ];
        DB::table('outbox_events')->insert([
            'id' => $event,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'available_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('NOTIFY studio_outbox');
        }
    }
}
