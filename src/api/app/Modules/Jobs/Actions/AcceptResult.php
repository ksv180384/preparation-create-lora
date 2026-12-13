<?php

namespace App\Modules\Jobs\Actions;

use App\Modules\Jobs\Jobs\PublishArtifact;
use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobAttempt;
use App\Modules\Jobs\Models\JobItem;
use App\Support\Idempotency\IdempotencyConflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AcceptResult
{
    public function execute(string $id, string $key, array $data): string
    {
        $fields = [$data['filename'], (int) $data['bytes'], $data['sha256'], $data['input_fingerprint']];
        if (isset($data['warning'])) {
            $fields[] = $data['warning'];
        }
        $hash = hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($id, $data, $hash, $key) {
            $queue = app(WorkQueue::class);
            $now = $queue->lock();
            $attempt = JobAttempt::findOrFail($id);
            abort_unless(hash_equals($attempt->token_hash, hash('sha256', $data['lease_token'])), 409);
            $previous = DB::table('complete_receipts')->where('attempt_id', $id)->first();
            if ($previous) {
                if ($previous->request_key !== $key || $previous->request_hash !== $hash) {
                    throw new IdempotencyConflict;
                }

                return $previous->id;
            }
            $queue->active($id, $data['lease_token'], $now);
            $item = JobItem::findOrFail($attempt->item_id);
            $job = Job::findOrFail($item->job_id);
            abort_unless($item->status === 'running' && $job->control !== 'cancel_requested' && hash_equals($item->input_fingerprint, $data['input_fingerprint']), 409);
            $receipt = (string) Str::uuid();
            DB::table('complete_receipts')->insert([
                'id' => $receipt,
                'attempt_id' => $id,
                'request_key' => $key,
                'request_hash' => $hash,
                'filename' => $data['filename'],
                'warning' => $data['warning'] ?? null,
                'bytes' => $data['bytes'],
                'sha256' => $data['sha256'],
                'input_fingerprint' => $item->input_fingerprint,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $item->transition('publishing');
            $attempt->update(['status' => 'publishing']);
            app(AllocateResource::class)->release($id);
            app(RefreshJob::class)->execute($job);
            PublishArtifact::dispatch($receipt)->afterCommit();

            return $receipt;
        });
    }
}
