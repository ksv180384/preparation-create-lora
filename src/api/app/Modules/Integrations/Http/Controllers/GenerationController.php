<?php

namespace App\Modules\Integrations\Http\Controllers;

use App\Modules\Datasets\Actions\ReviewOutpaint;
use App\Modules\Integrations\Actions\DeleteSceneVariant;
use App\Modules\Integrations\Actions\GenerateBackground;
use App\Modules\Integrations\Actions\QueueSceneRemoval;
use App\Modules\Integrations\Actions\ReconcileGeneration;
use App\Support\Idempotency\ExecuteIdempotentCommand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class GenerationController
{
    public function sceneVariants(Request $request, string $id, QueueSceneRemoval $action): JsonResponse
    {
        $data = $request->validate(['normalized_id' => 'required|uuid', 'mask_revision_id' => 'required|uuid']);
        $variants = $action->variants($request->session()->get('owner_id'), $id, $data['normalized_id'], $data['mask_revision_id']);

        return response()->json(['data' => $variants]);
    }

    public function deleteSceneVariant(Request $request, string $id, string $variant, DeleteSceneVariant $action): Response
    {
        $action->execute($request->session()->get('owner_id'), $id, $variant);

        return response()->noContent();
    }

    public function removePerson(Request $request, string $id, QueueSceneRemoval $action): JsonResponse|Response
    {
        $data = $request->validate([
            'normalized_id' => 'required|uuid',
            'mask_revision_id' => 'required|uuid',
            'redraw_from' => 'sometimes|required|uuid',
            'on_open' => 'sometimes|boolean',
        ]);
        $run = $action->execute(
            $request->session()->get('owner_id'),
            $id,
            $data['normalized_id'],
            $data['mask_revision_id'],
            $data['redraw_from'] ?? null,
            $data['on_open'] ?? false,
        );

        return $run ? response()->json(['data' => $run], 202) : response()->noContent();
    }

    public function latest(Request $request, string $draft, string $item, GenerateBackground $action): JsonResponse
    {
        return response()->json(['data' => $action->latestForItem($request->session()->get('owner_id'), $draft, $item)]);
    }

    public function create(Request $r, string $draft, string $item, GenerateBackground $action, ExecuteIdempotentCommand $once): JsonResponse
    {
        abort_if(array_diff(array_keys($r->all()), ['expected_version', 'plan_key', 'seed']) !== [], 422);
        $data = $r->validate(['expected_version' => 'required|integer|min:1', 'plan_key' => 'required|string|size:64', 'seed' => 'required|integer|between:0,2147483647']);
        $owner = $r->session()->get('owner_id');

        return $once->execute('outpaint:'.$owner.':'.$item, $r->header('Idempotency-Key'), $data, fn () => response()->json(['data' => $action->queue($owner, $draft, $item, $data)], 202));
    }

    public function reconcile(Request $r, string $id, GenerateBackground $action, ReconcileGeneration $reconcile): JsonResponse
    {
        $owner = $r->session()->get('owner_id');
        $run = $r->is('*/cancel') ? $reconcile->cancel($owner, $id) : $reconcile->check($action->owned($owner, $id));

        return response()->json(['data' => $run]);
    }

    public function review(Request $request, string $id, ReviewOutpaint $review): JsonResponse
    {
        $data = $request->validate([
            'expected_version' => 'required|integer|min:1',
            'artifact_id' => 'required|uuid',
            'qa_id' => 'required|uuid',
            'decision' => 'required|in:accept,reject',
            'reason' => 'nullable|string|max:1000',
        ]);

        return response()->json(['data' => $review->execute($request->session()->get('owner_id'), $id, $data)]);
    }

    public function show(Request $r, string $id, GenerateBackground $action): JsonResponse
    {
        return response()->json(['data' => $action->owned($r->session()->get('owner_id'), $id)->load('qa')]);
    }

    public function progress(Request $r, string $id, GenerateBackground $action): Response
    {
        $data = $r->validate([
            'lease_token' => 'required|string|max:128',
            'phase' => 'required|in:preparing,submitting,submitted,running,fetched',
            'external_id' => 'nullable|uuid',
            'runtime' => 'nullable|string|max:255',
            'qa' => 'nullable|array:algorithm,sha256,checks,signals',
            'qa.algorithm' => 'required_with:qa|in:result-qa-v1',
            'qa.sha256' => 'required_with:qa|regex:/^[a-f0-9]{64}$/',
            'qa.checks' => 'required_with:qa|array:canvas,scale,retained_pixels,mask_coverage', 'qa.checks.*' => 'boolean',
            'qa.signals' => 'required_with:qa|array', 'qa.signals.*' => 'string|max:80',
            'composition' => 'sometimes|array:algorithm,resampler,reference_sha256,source_sha256,crop_px,offset,retained,scale',
            'composition.crop_px' => 'sometimes|array|list|size:4',
            'composition.crop_px.*' => 'integer|min:0',
        ]);
        $action->progress($id, $data['lease_token'], $data['phase'], $data['external_id'] ?? null, $data['composition'] ?? null, $data['qa'] ?? null, $data['runtime'] ?? null);

        return response()->noContent();
    }
}
