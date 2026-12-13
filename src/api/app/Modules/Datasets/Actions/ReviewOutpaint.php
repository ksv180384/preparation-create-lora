<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Integrations\Actions\GenerateBackground;
use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Integrations\Models\ResultQa;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Library\Models\ImageAsset;
use App\Support\Storage\StudioStorage;
use App\Support\UserFacingHttpException;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReviewOutpaint
{
    public function execute(string $owner, string $id, array $data): array
    {
        return DB::transaction(function () use ($owner, $id, $data) {
            app(WorkQueue::class)->lock();
            $action = app(GenerateBackground::class);
            $run = $action->owned($owner, $id);
            $item = DraftItem::lockForUpdate()->findOrFail($run->draft_item_id);
            VersionConflict::check($item->version, $data['expected_version']);
            $spec = $item->transform_spec;
            $qa = ResultQa::where('run_id', $id)->findOrFail($data['qa_id']);
            $currentCandidate = $run->state === 'candidate_ready'
                && $run->artifact_id === $data['artifact_id']
                && $qa->artifact_id === $run->artifact_id
                && ($spec['generation_run_id'] ?? null) === $id
                && ($spec['plan']['key'] ?? null) === $run->plan_key;
            $currentProtection = $qa->protection_revision_id === $item->protection_revision_id
                && ImageAsset::whereKey($item->asset_id)
                    ->where('active_protection_id', $item->protection_revision_id)
                    ->exists();
            abort_unless($currentCandidate && $currentProtection, 409);

            $accept = $data['decision'] === 'accept';
            $spec['outpaint'] = $this->record($owner, $run, $qa, $spec['plan'], $data['decision'], $data['reason'] ?? null);
            $item->transform_spec = $spec;
            $item->artifact_id = $accept ? $qa->artifact_id : null;
            $item->qa_state = $accept ? 'outpaint_accepted' : 'outpaint_rejected';
            if ($accept) {
                $item->reviewCaptionForImage($qa->sha256);
            }
            $item->version++;
            $item->save();
            $item->draft()->increment('version');
            $action->change($run, $accept ? 'accepted' : 'rejected');

            return ['decision' => $data['decision'], 'review_id' => $spec['outpaint']['review_id'], 'version' => $item->version];
        }, 3);
    }

    /** Called under the work queue and source asset locks of the draft transaction. */
    public function usePrepared(string $owner, ImageAsset $asset, array $variant, bool $accept): array
    {
        $spec = $variant['spec'];
        $run = GenerationRun::where('collection_id', $asset->collection_id)->where('artifact_id', $variant['artifact'])
            ->lockForUpdate()->findOrFail($spec['generation_run_id']);
        $qa = ResultQa::where('run_id', $run->id)->where('artifact_id', $run->artifact_id)->firstOrFail();
        $plan = $spec['plan'];
        throw_unless($qa->integrity_passed && $qa->sha256 === $variant['sha256'] && $qa->protection_revision_id === $variant['protection'] && $plan['key'] === $run->plan_key, UserFacingHttpException::class, 409, 'Проверка результата изменилась.');
        $review = DB::table('generation_reviews')->where('qa_id', $qa->id)->where('decision', 'accept')->value('id');
        if ($run->state === 'accepted' && $review) {
            return $this->proof($run, $qa, $plan, $review, 'accept');
        }

        throw_unless($accept && $run->state === 'candidate_ready' && $qa->protection_revision_id === $asset->active_protection_id, UserFacingHttpException::class, 409, 'Проверьте и подтвердите выбранную дорисовку.');
        $proof = $this->record($owner, $run, $qa, $plan, 'accept', null);
        $original = DraftItem::lockForUpdate()->findOrFail($run->draft_item_id);
        if (($original->transform_spec['generation_run_id'] ?? null) === $run->id && $original->protection_revision_id === $qa->protection_revision_id) {
            $original->transform_spec = [...$original->transform_spec, 'outpaint' => $proof];
            $original->artifact_id = $qa->artifact_id;
            $original->qa_state = 'outpaint_accepted';
            $original->reviewCaptionForImage($qa->sha256);
            $original->version++;
            $original->save();
            $original->draft()->increment('version');
        }
        app(GenerateBackground::class)->change($run, 'accepted');

        return $proof;
    }

    private function record(string $owner, GenerationRun $run, ResultQa $qa, array $plan, string $decision, ?string $reason): array
    {
        if ($decision === 'accept') {
            $artifact = DB::table('studio_artifacts')->where('id', $qa->artifact_id)->firstOrFail();
            $path = app(StudioStorage::class)->path('artifacts', $artifact->storage_key);
            throw_unless($qa->integrity_passed && is_file($path) && hash_equals($qa->sha256, hash_file('sha256', $path)), UserFacingHttpException::class, 422, 'Нарушена целостность результата.');
        }
        $review = (string) Str::uuid();
        DB::table('generation_reviews')->insert(['id' => $review, 'qa_id' => $qa->id, 'artifact_id' => $qa->artifact_id,
            'owner_id' => $owner, 'decision' => $decision, 'reason' => $reason, 'created_at' => now()]);

        return $this->proof($run, $qa, $plan, $review, $decision);
    }

    private function proof(GenerationRun $run, ResultQa $qa, array $plan, string $review, string $decision): array
    {
        return [
            'run_id' => $run->id,
            'artifact_id' => $qa->artifact_id,
            'qa_id' => $qa->id,
            'review_id' => $review,
            'decision' => $decision,
            'checks' => $qa->checks,
            'signals' => $qa->signals,
            'sha256' => $qa->sha256,
            'mask_revision_id' => $qa->protection_revision_id,
            'workflow' => $run->workflow_revision,
            'workflow_sha256' => $run->workflow_hash,
            'models' => $run->model_versions,
            'seed' => $run->seed,
            'composition' => $run->parameters['composition'] ?? null,
            'generated_area_ratio' => $plan['generated_area_ratio'],
        ];
    }
}
