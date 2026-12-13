<?php

namespace App\Modules\Library\Http\Controllers;

use App\Modules\Datasets\Actions\RecommendDataset;
use App\Modules\Library\Actions\AcceptImageAnalysis;
use App\Modules\Library\Actions\AnalyzeCollection;
use App\Modules\Library\Actions\CompareCharacter;
use App\Modules\Library\Actions\CorrectPersonCount;
use App\Modules\Library\Actions\PersonDecision;
use App\Modules\Library\Actions\PrepareYoloeMask;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AnalysisController
{
    public function show(Request $r, string $collection, AnalyzeCollection $analysis): JsonResponse
    {
        return response()->json($analysis->results($r->session()->get('owner_id'), $collection));
    }

    public function queue(Request $r, string $collection, string $stage, AnalyzeCollection $analysis): JsonResponse
    {
        return response()->json($analysis->queue($r->session()->get('owner_id'), $collection, $stage), 202);
    }

    public function frame(Request $r, string $id, AnalyzeCollection $analysis): JsonResponse
    {
        return response()->json(['data' => $analysis->frame($r->session()->get('owner_id'), $id, $r->isMethod('post'))]);
    }

    public function mask(Request $r, string $id, PrepareYoloeMask $action): JsonResponse
    {
        $data = $r->validate(['analysis_key' => 'required|string|regex:/^[0-9a-f]{64}$/D', 'instance' => 'required|integer|between:0,1023']);
        $result = $action->execute($r->session()->get('owner_id'), $id, $data['analysis_key'], (int) $data['instance']);

        return response()->json($result, $result['status'] === 'ready' ? 200 : 202);
    }

    public function personCount(Request $request, string $id, PersonDecision $people): JsonResponse
    {
        $asset = ImageAsset::whereIn('collection_id', Collection::where('owner_id', $request->session()->get('owner_id'))->select('id'))
            ->findOrFail($id);

        return response()->json(['data' => [
            'name' => $asset->original_name, 'version' => $asset->version,
            'person' => $people->forAssets([$id])[$id],
        ]]);
    }

    public function correct(Request $r, string $id): JsonResponse
    {
        $undo = $r->is('*/undo');
        $rules = ['expected_version' => 'required|integer|min:1'];
        if (! $undo) {
            $rules += ['corrected_person_count' => 'required|integer|between:0,1024', 'reason' => 'required|string|max:1000'];
        }

        return response()->json(app(CorrectPersonCount::class)->execute($r->session()->get('owner_id'), $id, $r->validate($rules), $undo));
    }

    public function similarity(Request $r, string $id): Response
    {
        $data = $r->validate(['expected_version' => 'required|integer|min:1', 'reference' => 'required_without:verdict|boolean', 'verdict' => 'required_without:reference|in:same,different']);
        app(CompareCharacter::class)->mark($r->session()->get('owner_id'), $id, $data);

        return response()->noContent();
    }

    public function recommend(Request $r, string $collection): JsonResponse
    {
        $options = $r->validate(['limit' => 'sometimes|integer|between:1,2000', 'pinned' => 'sometimes|array|max:2000', 'pinned.*' => 'uuid|distinct', 'draft_id' => 'sometimes|uuid']);

        return response()->json(app(RecommendDataset::class)->execute($r->session()->get('owner_id'), $collection, $options));
    }

    public function coverage(Request $r, string $id): Response
    {
        $data = $r->validate(['expected_version' => 'required|integer|min:1', 'tags' => 'present|array:framing,angle,pose,outfit,background', 'tags.*' => 'required|string|max:64']);
        app(CompareCharacter::class)->mark($r->session()->get('owner_id'), $id, $data);

        return response()->noContent();
    }

    public function complete(Request $r, string $id, AcceptImageAnalysis $analysis): Response
    {
        $data = $r->validate(['lease_token' => 'required|string|max:128', 'result' => 'required|array|max:32']);
        $analysis->execute($id, $data['lease_token'], $data['result']);

        return response()->noContent();
    }
}
