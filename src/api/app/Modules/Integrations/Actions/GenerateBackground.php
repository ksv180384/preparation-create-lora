<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Realtime\Actions\RecordEvent;
use App\Support\UserFacingHttpException;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GenerateBackground
{
    public function queue(string $owner, string $draft, string $id, array $data): GenerationRun
    {
        return DB::transaction(function () use ($owner, $draft, $id, $data) {
            app(WorkQueue::class)->lock();
            $item = DraftItem::where('draft_id', $draft)->whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->lockForUpdate()->findOrFail($id);
            VersionConflict::check($item->version, $data['expected_version']);
            $plan = $item->transform_spec['plan'] ?? [];
            throw_unless(($item->transform_spec['confirmed'] ?? false) && ($plan['kind'] ?? '') === 'canvas' && hash_equals($plan['key'], $data['plan_key']), UserFacingHttpException::class, 422, 'Сначала подтвердите план расширения.');
            $asset = ImageAsset::findOrFail($item->asset_id);
            abort_unless($asset->active_protection_id && $asset->active_protection_id === $plan['protection_revision_id'], 409);
            [$w,$h] = $plan['canvas'];
            throw_unless($w % 8 === 0 && $h % 8 === 0 && $w * $h <= 1048576, UserFacingHttpException::class, 422, 'Для данного workflow стороны кратны 8, площадь до 1 Мп.');
            $pending = GenerationRun::whereKey($item->transform_spec['generation_run_id'] ?? null)->where('workflow_hash', ComfyWorkflow::GRAPH_SHA)->where('seed', $data['seed'])->whereNotIn('state', ['failed', 'cancelled', 'discarded', 'rejected'])->first();
            if ($pending) {
                return $pending;
            }
            $run = $this->startRun($owner, $asset, $plan, $data['seed'], $id);
            $spec = $item->transform_spec;
            unset($spec['outpaint']);
            $item->transform_spec = [...$spec, 'generation_run_id' => $run->id];
            $item->artifact_id = null;
            $item->qa_state = 'stale';
            $item->version++;
            $item->save();
            $item->draft()->increment('version');
            $this->event($run);

            return $run;
        });
    }

    /** Called under the work queue lock after validating the source and its mask. */
    public function startRun(string $owner, ImageAsset $asset, array $plan, int $seed, ?string $draftItem): GenerationRun
    {
        $config = app(ComfyWorkflow::class);
        $def = $config->definition();
        $url = $config->settings($owner)['base_url'];
        $source = DB::table('asset_outputs as o')->join('artifacts as a', 'a.id', '=', 'o.artifact_id')->where(['o.asset_id' => $asset->id, 'o.stage' => 'normalize'])->when(isset($plan['normalized_id']), fn ($q) => $q->where('a.id', $plan['normalized_id']))->firstOrFail(['a.storage_key', 'a.sha256']);
        $runId = (string) Str::uuid();
        $inputs = ['run_id' => $runId, 'asset_id' => $asset->id, 'draft_item_id' => $draftItem, 'plan' => $plan, 'source_key' => $source->storage_key, 'source_sha256' => $source->sha256, 'base_url' => $url, 'workflow_revision' => $def['revision'], 'workflow_hash' => $def['hash'], 'seed' => $seed];
        $mask = DB::table('protection_revisions as r')->join('mask_artifacts as m', 'm.id', '=', 'r.mask_artifact_id')->where('r.id', $asset->active_protection_id)->firstOrFail(['m.storage_key', 'm.sha256']);
        $inputs['mask_key'] = $mask->storage_key;
        $inputs['mask_sha256'] = $mask->sha256;
        $job = app(CreateJob::class)->execute($asset->collection_id, [['stage' => 'comfy_generate', 'resource_class' => 'gpu', 'inputs' => $inputs]]);

        return GenerationRun::create([
            'id' => $runId,
            'collection_id' => $asset->collection_id,
            'draft_item_id' => $draftItem,
            'scene_asset_id' => $draftItem === null ? $asset->id : null,
            'job_id' => $job->id,
            'state' => 'queued',
            'base_url' => $url,
            'workflow_revision' => $def['revision'],
            'workflow_hash' => $def['hash'],
            'model_versions' => $def['models'],
            'seed' => $seed,
            'plan_key' => $plan['key'],
            'parameters' => [...$def['parameters'], 'canvas' => $plan['canvas']],
            'version' => 1,
        ]);
    }

    public function event(GenerationRun $run): void
    {
        app(RecordEvent::class)->execute('generation.updated', 'generation', $run->id, $run->version, $run->collection_id, ['state' => $run->state, 'job_id' => $run->job_id]);
    }

    public function change(GenerationRun $run, string $state, array $values = []): void
    {
        $run->forceFill([...$values, 'state' => $state, 'version' => $run->version + 1])->save();
        $this->event($run);
    }

    public function progress(string $attemptId, string $token, string $phase, ?string $external, ?array $composition = null, ?array $qa = null, ?string $runtime = null): void
    {
        DB::transaction(function () use ($attemptId, $token, $phase, $external, $composition, $qa, $runtime) {
            $queue = app(WorkQueue::class);
            $attempt = $queue->active($attemptId, $token, $queue->lock());
            $item = JobItem::findOrFail($attempt->item_id);
            abort_unless(in_array($item->stage, ['comfy_generate', 'comfy_recover'], true), 409);
            $run = GenerationRun::lockForUpdate()->findOrFail($item->inputs['run_id']);
            abort_if($run->cancel_requested || $run->job_id !== $item->job_id, 409);
            if ($external !== null) {
                abort_unless(hash_equals($run->id, $external), 409);
            }
            $from = ['preparing' => ['queued'], 'submitting' => ['preparing'], 'submitted' => ['submitting'], 'running' => ['submitted'], 'fetched' => ['submitted', 'running', 'recovering']];
            if ($run->state === $phase && $run->attempt_id === $attemptId) {
                return;
            }
            abort_unless(in_array($run->state, $from[$phase] ?? [], true), 409);
            if ($phase === 'preparing') {
                $run->model_versions = [...$run->model_versions, 'runtime' => $runtime];
            }
            if ($phase === 'fetched' && $composition !== null) {
                abort_if($run->scene_asset_id !== null, 422);
                $plan = $item->inputs['plan'];
                $fullSource = [0, 0, ...$plan['source']];
                abort_unless(($composition['source_sha256'] ?? '') === $item->inputs['source_sha256']
                    && ($composition['crop_px'] ?? $fullSource) === ($plan['crop_px'] ?? $fullSource)
                    && ($composition['offset'] ?? null) === $plan['offset']
                    && ($composition['retained'] ?? null) === $plan['retained'], 422);
                $run->parameters = [...$run->parameters, 'composition' => $composition, 'qa_report' => $qa];
            }
            $this->change($run, $phase, ['attempt_id' => $attemptId, 'external_id' => $external ?? $run->external_id]);
        });
    }

    public function latestForItem(string $owner, string $draft, string $id): ?GenerationRun
    {
        $item = DraftItem::where('draft_id', $draft)->whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->findOrFail($id);

        if (isset($item->transform_spec['generation_run_id'])) {
            $run = GenerationRun::with('qa')->find($item->transform_spec['generation_run_id']);
        } else {
            $run = GenerationRun::with('qa')->where('draft_item_id', $id)->where('plan_key', $item->transform_spec['plan']['key'] ?? null)->latest()->orderByDesc('id')->first();
        }

        return $run?->setAttribute('item_version', $item->version);
    }

    public function owned(string $owner, string $id): GenerationRun
    {
        return GenerationRun::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->findOrFail($id);
    }
}
