<?php

namespace App\Modules\Library\Http\Controllers;

use App\Modules\Library\Actions\ConfirmProtection;
use App\Modules\Library\Actions\SaveProtection;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\ProtectionRevision;
use App\Support\Storage\StudioStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProtectionController
{
    private const MASK_FIELDS = ['id', 'bounds', 'normalized_width', 'normalized_height', 'margin', 'review_state'];

    private function asset(Request $r, string $id): ImageAsset
    {
        return ImageAsset::whereIn('collection_id', Collection::where('owner_id', $r->session()->get('owner_id'))->select('id'))->findOrFail($id);
    }

    public function show(Request $r, string $id): JsonResponse
    {
        $asset = $this->asset($r, $id);
        $mask = ProtectionRevision::find($asset->active_protection_id);

        return response()->json([
            'version' => $asset->version,
            'crop' => $asset->frame_crop,
            'crop_version' => $asset->frame_crop_version,
            'normalized' => DB::table('asset_outputs')->where(['asset_id' => $id, 'stage' => 'normalize'])->value('artifact_id'),
            'mask' => $mask ? ['review_state' => $mask->reviewStateFor($asset)] + $mask->only(self::MASK_FIELDS) : null,
        ]);
    }

    public function confirm(Request $r, string $id, ConfirmProtection $action): Response
    {
        $data = $r->validate(['revision' => 'required|uuid', 'normalized' => 'required|uuid']);
        $action->execute($r->session()->get('owner_id'), $id, $data['revision'], $data['normalized']);

        return response()->noContent();
    }

    public function save(Request $r, string $id, SaveProtection $action): JsonResponse
    {
        $data = $r->validate([
            'expected_version' => 'required|integer|min:1',
            'mask' => 'required_without:clear|file|max:24576',
            'clear' => 'sometimes|accepted|prohibits:mask',
            'margin' => 'required|numeric|between:0,0.5',
            'confirmed' => 'sometimes|boolean',
            'model' => 'nullable|string|max:128',
            'model_version' => 'required_with:model|nullable|string|max:128',
            'confidence' => 'required_with:model|nullable|numeric|between:0,1',
        ]);

        $mask = $action->execute($r->session()->get('owner_id'), $id, $r->file('mask')?->getPathname(), $data);

        $result = $mask?->only(self::MASK_FIELDS);
        if ($mask && $mask->review_state !== 'confirmed') {
            $result['review_state'] = $mask->reviewStateFor($this->asset($r, $id));
        }

        return response()->json(['data' => $result], 201);
    }

    public function mask(Request $r, string $id, StudioStorage $storage): BinaryFileResponse
    {
        $asset = $this->asset($r, $id);
        abort_if($asset->active_protection_id === null, 404);
        abort_if($r->has('current') && $r->query('current') !== $asset->active_protection_id, 409);
        $rev = ProtectionRevision::where('asset_id', $id)->findOrFail($asset->active_protection_id);
        $blob = DB::table('mask_artifacts')->where('id', $rev->mask_artifact_id)->firstOrFail();
        $path = $storage->path('artifacts', $blob->storage_key);
        abort_unless(is_file($path) && hash_equals($blob->sha256, hash_file('sha256', $path)), 404);

        return response()->file($path, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }
}
