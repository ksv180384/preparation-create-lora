<?php

namespace App\Modules\Jobs\Http\Controllers;

use App\Modules\Jobs\Actions\ControlJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JobControlController
{
    public function __invoke(Request $request, string $id, string $command, ControlJob $control): JsonResponse
    {
        $job = $control->execute($request->session()->get('owner_id'), $id, $command);

        return response()->json(['data' => $job, 'meta' => (object) []], $command === 'retry-failed' ? 202 : 200);
    }
}
