<?php

namespace App\Modules\Datasets\Http\Controllers;

use App\Modules\Datasets\Actions\ListPreparedFrames;
use App\Modules\Datasets\Actions\PrepareGeometryPlan;
use App\Modules\Datasets\Actions\PreviewTrainerGeometry;
use App\Modules\Datasets\Actions\TrainerProfile;
use App\Modules\Datasets\Actions\TransformDraftItem;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\ProtectionRevision;
use App\Support\Idempotency\ExecuteIdempotentCommand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GeometryController
{
    public function trainer(Request $request, string $draft, string $item, PreviewTrainerGeometry $preview): JsonResponse
    {
        $record = DraftItem::where('draft_id', $draft)->whereIn('collection_id', Collection::where('owner_id', $request->session()->get('owner_id'))->select('id'))->findOrFail($item);

        return response()->json(['data' => $preview->forItem($record)]);
    }

    public function plan(Request $request, string $draft, string $item, PrepareGeometryPlan $action): JsonResponse
    {
        $apply = $request->is('*/confirm');

        return response()->json(['data' => $action->execute($request->session()->get('owner_id'), $draft, $item, $this->planInputs($request, $apply), $apply)]);
    }

    public function destinations(Request $request, string $id): JsonResponse
    {
        $asset = ImageAsset::whereIn('collection_id', Collection::where('owner_id', $request->session()->get('owner_id'))->select('id'))->findOrFail($id);
        $items = DraftItem::where('asset_id', $id)->with('draft:id,name,profile_id')->orderByDesc('updated_at')->orderBy('id')->get();
        $outpaints = DB::table('generation_runs as run')
            ->join('studio_artifacts as image', 'image.id', '=', 'run.artifact_id')
            ->whereIn('run.id', $items->pluck('transform_spec.generation_run_id')->filter()->unique())
            ->where('run.collection_id', $asset->collection_id)->whereNull('image.discarded_at')
            ->whereIn('run.state', ['accepted', 'candidate_ready'])
            ->get(['run.id', 'run.draft_item_id', 'run.plan_key', 'run.artifact_id', 'run.state'])->keyBy('id');

        $jobs = DB::table('job_items')->where('stage', 'transform')
            ->where('inputs->asset_id', $id)->whereNotNull('inputs->transform->plan->key')
            ->orderBy('id')->get(['job_id', 'inputs'])->mapWithKeys(function ($row) {
                $inputs = json_decode($row->inputs, true, flags: JSON_THROW_ON_ERROR);

                return [$inputs['transform']['plan']['key'] => $row->job_id];
            });

        return response()->json(['data' => [
            'version' => $asset->version,
            'normalized' => DB::table('asset_outputs')->where(['asset_id' => $id, 'stage' => 'normalize'])->value('artifact_id'),
            'protection_id' => $asset->active_protection_id,
            'review_state' => ProtectionRevision::find($asset->active_protection_id)?->reviewStateFor($asset),
            'drafts' => $items->map(function (DraftItem $item) use ($jobs, $outpaints) {
                $plan = $item->transform_spec['plan'] ?? null;
                $run = $outpaints->get($item->transform_spec['generation_run_id'] ?? '');
                $saved = $run && $run->plan_key === ($plan['key'] ?? null) && match ($run->state) {
                    'accepted' => $item->artifact_id === $run->artifact_id,
                    'candidate_ready' => ! $item->artifact_id && $item->id === $run->draft_item_id && $item->protection_revision_id === ($plan['protection_revision_id'] ?? null),
                    default => false,
                };

                return ['draft' => $item->draft_id, 'item' => $item->id, 'profile_id' => $item->draft->profile_id ?? TransformDraftItem::PROFILE,
                    'name' => $item->draft->name, 'version' => $item->version, 'artifact' => $item->artifact_id, 'job' => $jobs->get($plan['key'] ?? ''), 'plan' => $plan,
                    'saved_outpaint' => $saved ? ['artifact' => $run->artifact_id, 'state' => $run->state] : null];
            }),
        ]]);
    }

    public function preparedFrames(Request $request, string $id, ListPreparedFrames $frames): JsonResponse
    {
        $asset = ImageAsset::whereHas('collection', fn ($query) => $query->where('owner_id', $request->session()->get('owner_id')))->findOrFail($id);

        return response()->json(['data' => $frames->forAsset($asset)]);
    }

    public function framePlan(Request $request, string $id, PrepareGeometryPlan $action, ExecuteIdempotentCommand $idempotency): JsonResponse
    {
        $apply = $request->is('*/confirm');
        $owner = $request->session()->get('owner_id');
        $data = $this->planInputs($request, $apply) + $request->validate(['profile_id' => ['sometimes', 'string', Rule::in(app(TrainerProfile::class)->selectableIds())]]);
        $command = fn () => response()->json(['data' => $action->forNewDraft($owner, $id, $data, $apply)]);

        return $apply ? $idempotency->execute('frame-plan:'.$owner.':'.$id, $request->header('Idempotency-Key'), $data, $command) : $command();
    }

    private function planInputs(Request $request, bool $apply): array
    {
        $rules = ['expected_version' => 'required|integer|min:1', 'targets' => 'required|array|list|min:1|max:12', 'targets.*' => 'required|array|list|size:2', 'targets.*.*' => 'required|integer|between:1,8192'];
        $rules += [
            'frame_rect' => 'sometimes|array|list|size:4|prohibits:crop_px',
            'frame_rect.*' => 'required|integer|between:-100000000,100000000',
        ];
        if ($request->has('frame_rect')) {
            $rules['targets'] = 'required|array|list|size:1';
        }
        if ($apply) {
            $rules += [
                'key' => 'required|string|size:64',
                'confirmed' => 'required|accepted',
                'crop_px' => 'sometimes|array|list|size:4',
                'crop_px.*' => 'required|integer|min:0',
            ];
        }

        return $request->validate($rules);
    }

    public function update(Request $request, string $draft, string $item, TransformDraftItem $transform): JsonResponse
    {
        $data = $request->validate([
            'expected_version' => 'required|integer|min:1',
            'crop' => 'present|nullable|array|list|size:4',
            'crop.*' => 'required|numeric|between:0,1',
            'max_edge' => 'nullable|integer|between:1,50000',
        ]);

        return response()->json(['data' => $transform->execute($request->session()->get('owner_id'), $draft, $item, $data)]);
    }
}
