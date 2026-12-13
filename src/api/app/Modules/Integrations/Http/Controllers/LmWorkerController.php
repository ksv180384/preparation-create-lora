<?php

namespace App\Modules\Integrations\Http\Controllers;

use App\Modules\Integrations\Actions\CompleteLmRequest;
use App\Modules\Integrations\Actions\ReconcileLmGpu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LmWorkerController
{
    public function recovery(ReconcileLmGpu $reconcile): Response|JsonResponse
    {
        $probe = $reconcile->probe();

        return $probe ? response()->json($probe)->header('Cache-Control', 'no-store') : response()->noContent();
    }

    public function idle(Request $request, string $id, ReconcileLmGpu $reconcile): Response
    {
        $reconcile->release($id, $request->validate([
            'model' => 'required|string', 'status' => 'required|in:idle',
            'queued' => 'required|integer|in:0', 'comfy_url' => 'required|string',
            'comfy_status' => 'required|in:empty,not_listening',
            'last_used_ms' => 'required|integer|min:1', 'issued_at' => 'required|integer',
        ]));

        return response()->noContent();
    }

    public function settings(Request $request, string $id, CompleteLmRequest $lm): JsonResponse
    {
        return response()->json($lm->settings($id, (string) $request->header('X-Lease-Token')))->header('Cache-Control', 'no-store');
    }

    public function complete(Request $request, string $id, CompleteLmRequest $lm): Response
    {
        $data = $request->validate([
            'lease_token' => 'required|string|max:128',
            'result' => 'required|array',
            'private_response' => 'nullable|string|max:131072',
        ]);
        $lm->execute($id, $data['lease_token'], $data['result'], $data['private_response'] ?? null);

        return response()->noContent();
    }
}
