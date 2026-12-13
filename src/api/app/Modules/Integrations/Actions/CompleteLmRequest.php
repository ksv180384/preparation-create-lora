<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Datasets\Actions\SaveCaption;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Jobs\Actions\AllocateResource;
use App\Modules\Jobs\Actions\RefreshJob;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobAttempt;
use App\Modules\Jobs\Models\JobItem;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class CompleteLmRequest
{
    public function settings(string $id, string $token): array
    {
        return DB::transaction(function () use ($id, $token) {
            $queue = app(WorkQueue::class);
            $attempt = $queue->active($id, $token, $queue->lock());
            $item = JobItem::findOrFail($attempt->item_id);
            abort_unless(str_starts_with($item->stage, 'lm_'), 409);
            $settings = DB::table('lm_settings')->where('id', $item->inputs['settings_id'])->firstOrFail();

            app(ConfigureLmStudio::class)->checkDestination($settings->base_url, $settings->confirmed_external_url);

            return [
                'base_url' => $settings->base_url,
                'native_url' => $settings->native_url,
                'model' => $settings->model,
                'timeout' => $settings->timeout,
                'token' => $settings->secret ? Crypt::decryptString($settings->secret) : null,
            ];
        });
    }

    public function execute(string $id, string $token, array $result, ?string $private): void
    {
        DB::transaction(function () use ($id, $token, $result, $private) {
            $queue = app(WorkQueue::class);
            $now = $queue->lock();
            $attempt = JobAttempt::findOrFail($id);
            abort_unless(hash_equals($attempt->token_hash, hash('sha256', $token)), 409);
            $hash = hash('sha256', json_encode([$result, $private], JSON_THROW_ON_ERROR));
            $receipt = DB::table('lm_results')->where('attempt_id', $id)->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->request_hash, $hash), 409);

                return;
            }
            $queue->active($id, $token, $now);
            $item = JobItem::findOrFail($attempt->item_id);
            $job = Job::findOrFail($item->job_id);
            abort_unless(str_starts_with($item->stage, 'lm_') && $job->control !== 'cancel_requested', 409);
            if ($item->stage === 'lm_caption') {
                abort_unless(is_string($result['caption'] ?? null) && filled($result['caption']) && mb_strlen($result['caption']) <= 4200 && filled($private), 422);
            }
            if ($item->stage === 'lm_caption' && isset($item->inputs['frame_crop_version'])) {
                $result['disposition'] = 'suggestion';
            } elseif ($item->stage === 'lm_caption') {
                $inputs = $item->inputs;
                $target = DraftItem::findOrFail($inputs['draft_item_id']);
                $revision = app(SaveCaption::class)->execute($target, $inputs['item_version'], $result['caption'], 'generated', $item->input_fingerprint, [
                    'attempt_id' => $id,
                    'protection_revision_id' => $inputs['protection_revision_id'] ?? null,
                    'reasoning_off_requested' => $result['reasoning_off_requested'] ?? false,
                    'artifact_id' => $inputs['artifact_id'],
                    'image_sha256' => $inputs['image_sha256'],
                    'settings_version' => $inputs['settings_version'],
                    'model' => $result['actual_model'],
                    'prompt' => $inputs['policy'],
                ], $inputs['replace_locked'] ?? false);
                $result['revision_id'] = $revision->id;
                $result['disposition'] = $target->refresh()->active_caption_id === $revision->id ? 'active' : 'proposal';
            }
            DB::table('lm_results')->insert([
                'attempt_id' => $id,
                'item_id' => $item->id,
                'result' => json_encode($result, JSON_THROW_ON_ERROR),
                'request_hash' => $hash,
                'private_response' => $private !== null ? Crypt::encryptString($private) : null,
                'created_at' => $now,
            ]);
            app(LmCircuit::class)->success($item->stage);
            $item->transition('publishing');
            $item->transition('succeeded');
            $attempt->update(['status' => 'succeeded']);
            app(AllocateResource::class)->release($id);
            app(RefreshJob::class)->execute($job);
        });
    }
}
