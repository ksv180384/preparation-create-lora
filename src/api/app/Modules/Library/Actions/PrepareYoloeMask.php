<?php

namespace App\Modules\Library\Actions;

use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Support\UserFacingHttpException;
use Illuminate\Support\Facades\DB;

class PrepareYoloeMask
{
    /** Resolve the selected instance on the server and reuse a matching completed or active job. */
    public function execute(string $owner, string $id, string $key, int $index): array
    {
        return DB::transaction(function () use ($owner, $id, $key, $index) {
            app(WorkQueue::class)->lock();
            $asset = ImageAsset::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->findOrFail($id);
            $algorithm = AnalyzeCollection::ALGORITHMS['cv_yoloe'];
            $row = DB::table('asset_analyses')->where(['asset_id' => $id, 'stage' => 'cv_yoloe', 'algorithm' => $algorithm, 'fingerprint' => $key])->firstOrFail();
            $result = json_decode($row->result, true, flags: JSON_THROW_ON_ERROR);
            $hit = $result['boxes'][$index] ?? null;
            abort_unless($hit, 422);
            $tasks = JobItem::where('stage', 'yoloe_mask')->where('inputs->analysis_key', $key)->where('inputs->instance', $index);
            $artifact = DB::table('studio_artifacts as a')->join('complete_receipts as r', 'r.id', '=', 'a.receipt_id')
                ->join('job_attempts as t', 't.id', '=', 'r.attempt_id')->whereIn('t.item_id', (clone $tasks)->select('id'))->value('a.id');
            if ($artifact) {
                return ['status' => 'ready', 'artifact' => $artifact, 'confidence' => $hit['confidence'], 'model_version' => $algorithm];
            }
            $running = (clone $tasks)->whereNotIn('status', ['failed', 'cancelled', 'skipped', 'succeeded'])->first();
            if ($running) {
                return ['status' => 'pending', 'job_id' => $running->job_id];
            }
            throw_unless(AnalyzeCollection::yoloeAvailable(), UserFacingHttpException::class, 503, 'Обработчик YOLOE недоступен.');
            $inputs = ['asset_id' => $id, 'source_sha256' => $asset->sourceFile->sha256, 'algorithm' => $algorithm, 'analysis_key' => $key, 'instance' => $index, 'box' => $hit['box']];
            $job = app(CreateJob::class)->execute($asset->collection_id, [['stage' => 'yoloe_mask', 'resource_class' => 'gpu', 'inputs' => $inputs]]);

            return ['status' => 'pending', 'job_id' => $job->id];
        });
    }
}
