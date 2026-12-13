<?php

namespace App\Modules\Library\Actions;

use App\Modules\Jobs\Actions\AllocateResource;
use App\Modules\Jobs\Actions\RefreshJob;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobAttempt;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AcceptImageAnalysis
{
    public function execute(string $id, string $token, array $result): void
    {
        DB::transaction(function () use ($id, $token, $result) {
            $queue = app(WorkQueue::class);
            $now = $queue->lock();
            $attempt = JobAttempt::findOrFail($id);
            abort_unless(hash_equals($attempt->token_hash, hash('sha256', $token)), 409);
            $hash = hash('sha256', json_encode($result, JSON_THROW_ON_ERROR));
            $receipt = DB::table('analysis_receipts')->where('attempt_id', $id)->first() ?? DB::table('asset_analyses')->where('attempt_id', $id)->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->receipt_hash, $hash), 409);

                return;
            }
            $queue->active($id, $token, $now);
            $item = JobItem::findOrFail($attempt->item_id);
            $job = Job::findOrFail($item->job_id);
            abort_unless(isset(AnalyzeCollection::ALGORITHMS[$item->stage]) && $job->control !== 'cancel_requested', 409);
            $rules = match ($item->stage) {
                'cv_embedding' => [
                    'image' => 'required|array|size:148',
                    'image.*' => 'numeric|between:0,1',
                    'face' => 'nullable|array|size:148',
                    'face.*' => 'numeric|between:0,1',
                ],
                'cv_people', 'cv_yoloe' => [
                    'ambiguous' => 'required|boolean',
                    'weak_count' => 'required|integer|min:0',
                    'count' => 'nullable|integer|between:1,1024',
                    'confidence' => 'required|numeric|between:0,1',
                    'state' => 'required|in:unknown,detected',
                    'backend' => 'required|in:cpu,cuda',
                    'boxes' => 'present|array|max:1024',
                    'boxes.*.confidence' => 'required|numeric|between:0,1',
                    'boxes.*.box' => 'required|array|size:4',
                    'boxes.*.box.*' => 'numeric|between:0,1',
                ],
                'cv_quality' => [
                    'dhash' => 'required|regex:/^[0-9a-f]{16}$/D',
                    'width' => 'required|integer|min:1',
                    'height' => 'required|integer|min:1',
                    'sharpness' => 'required|numeric|min:0',
                ],
            };
            $data = Validator::make($result, $rules)->validate();
            $input = $item->inputs;
            DB::table('asset_analyses')->insertOrIgnore([
                'attempt_id' => $id,
                'asset_id' => $input['asset_id'],
                'stage' => $item->stage,
                'algorithm' => $input['algorithm'],
                'fingerprint' => $input['analysis_key'],
                'receipt_hash' => $hash,
                'result' => json_encode($data, JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
            DB::table('analysis_receipts')->insert(['attempt_id' => $id, 'receipt_hash' => $hash]);
            if (in_array($item->stage, ['cv_people', 'cv_yoloe'], true)) {
                $asset = ImageAsset::withTrashed()->lockForUpdate()->findOrFail($input['asset_id']);
                app(CorrectPersonCount::class)->changed($asset);
            }
            $item->transition('publishing');
            $item->transition('succeeded');
            $attempt->update(['status' => 'succeeded']);
            app(AllocateResource::class)->release($id);
            app(RefreshJob::class)->execute($job);
        });
    }
}
