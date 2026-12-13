<?php

namespace App\Modules\Datasets\Http\Controllers;

use App\Modules\Datasets\Actions\GenerateAssetCaption;
use App\Modules\Datasets\Actions\GenerateDraftCaption;
use App\Support\Idempotency\ExecuteIdempotentCommand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GenerateCaptionController
{
    public function create(Request $request, string $draft, string $item, GenerateDraftCaption $generate, ExecuteIdempotentCommand $idempotency): JsonResponse
    {
        $data = $this->options($request, ['expected_version' => 'required|integer|min:1']);
        $owner = $request->session()->get('owner_id');

        return $idempotency->execute('caption:'.$owner.':'.$item, $request->header('Idempotency-Key'), $data, fn () => response()->json(['data' => ['id' => $generate->execute($owner, $draft, $item, $data)->id]], 202));
    }

    public function source(Request $request, string $id, GenerateAssetCaption $generate, ExecuteIdempotentCommand $once): JsonResponse
    {
        $data = $this->options($request, ['frame_crop_version' => 'required|integer|min:0',
            'frame_item_id' => 'required_with:frame_artifact_id|uuid', 'frame_artifact_id' => 'required_with:frame_item_id|uuid']);
        $owner = $request->session()->get('owner_id');

        return $once->execute('source-caption:'.$owner.':'.$id, $request->header('Idempotency-Key'), $data, fn () => response()->json(['data' => ['id' => $generate->queue($owner, $id, $data)->id]], 202));
    }

    public function apply(Request $request, string $id, GenerateAssetCaption $generate, ExecuteIdempotentCommand $once): JsonResponse
    {
        $data = $request->validate([
            'expected_version' => 'required|integer|min:1',
            'expected_caption_revision_id' => 'sometimes|nullable|uuid',
            'job_id' => 'required|uuid',
        ]);
        $owner = $request->session()->get('owner_id');

        return $once->execute('apply-source-caption:'.$owner.':'.$id, $request->header('Idempotency-Key'), $data, fn () => response()->json(['data' => $generate->apply($owner, $id, $data)]));
    }

    private function options(Request $request, array $version): array
    {
        return $request->validate($version + [
            'language' => 'required|in:en,ru',
            'goal' => 'required|in:character,clothing,style',
            'trigger' => ['nullable', 'string', 'max:80', 'regex:/^[\pL\pN_-]+$/u'],
            'detail' => 'required|in:short,detailed',
            'format' => 'sometimes|in:sentence,tags',
        ]);
    }
}
