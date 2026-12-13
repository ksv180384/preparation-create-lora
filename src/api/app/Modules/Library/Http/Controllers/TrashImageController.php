<?php

namespace App\Modules\Library\Http\Controllers;

use App\Modules\Library\Actions\DeleteImage;
use App\Modules\Library\Actions\TrashImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrashImageController
{
    public function destroy(Request $request, string $id, DeleteImage $action): JsonResponse
    {
        $data = $request->validate(['expected_version' => 'required|integer|min:1', 'confirmed' => 'required|accepted']);
        $removed = $action->request($request->session()->get('owner_id'), $id, (int) $data['expected_version']);

        return response()->json(['data' => ['id' => $id, 'pending' => ! $removed]], $removed ? 200 : 202);
    }

    public function __invoke(Request $request, string $id, TrashImage $action): JsonResponse
    {
        $data = $request->validate(['expected_version' => 'required|integer|min:1']);
        $result = $action->execute($request->session()->get('owner_id'), $id, (int) $data['expected_version'], $request->isMethod('post'));

        return response()->json(['data' => $result, 'meta' => (object) []]);
    }
}
