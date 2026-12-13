<?php

namespace App\Modules\Library\Http\Controllers;

use App\Modules\Library\Actions\SaveFrameCrop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FrameCropController
{
    public function __invoke(Request $request, string $id, SaveFrameCrop $action): JsonResponse
    {
        $data = $request->validate([
            'expected_version' => 'required|integer|min:0',
            'rect' => 'required|array|list|size:4',
            'rect.*' => 'required|integer|between:-100000000,100000000',
            'target' => 'required|array|list|size:2',
            'target.*' => 'required|integer|between:1,8192',
        ]);

        return response()->json(['data' => $action->execute($request->session()->get('owner_id'), $id, $data)]);
    }
}
