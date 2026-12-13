<?php

namespace App\Modules\Library\Http\Controllers;

use App\Modules\Datasets\Actions\SaveCaption;
use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssetCaptionController
{
    private function asset(Request $request, string $id): ImageAsset
    {
        return ImageAsset::whereIn('collection_id', Collection::where('owner_id', $request->session()->get('owner_id'))->select('id'))->findOrFail($id);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $asset = $this->asset($request, $id);
        $revision = CaptionRevision::find($asset->base_caption_revision_id);

        return response()->json(['data' => [
            'id' => $id,
            'collection_id' => $asset->collection_id,
            'name' => $asset->original_name,
            'text' => $revision->text ?? '',
            'caption_revision_id' => $revision?->id,
            'version' => $asset->version,
            'locked' => (bool) $asset->base_caption_locked,
            'source' => $revision?->source,
        ], 'meta' => (object) []])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, string $id, SaveCaption $save): JsonResponse
    {
        $asset = $this->asset($request, $id);
        $data = $request->validate(['expected_version' => 'required|integer|min:1', 'text' => 'present|nullable|string|max:65535',
            'frame_item_id' => 'required_with:frame_artifact_id|uuid', 'frame_artifact_id' => 'required_with:frame_item_id|uuid']);
        $version = (int) $data['expected_version'];
        $selection = isset($data['frame_item_id']) ? ['frame_item_id' => $data['frame_item_id'], 'frame_artifact_id' => $data['frame_artifact_id']] : [];
        $revision = $save->execute($asset, $version, (string) $data['text'], modelMetadata: $selection);

        return response()->json(['data' => [
            'caption_revision_id' => $revision->id,
            'version' => $version + 1,
            'locked' => true,
            'source' => 'manual',
        ], 'meta' => (object) []]);
    }
}
