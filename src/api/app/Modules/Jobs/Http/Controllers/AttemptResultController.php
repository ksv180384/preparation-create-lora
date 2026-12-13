<?php

namespace App\Modules\Jobs\Http\Controllers;

use App\Modules\Jobs\Actions\AcceptResult;
use App\Modules\Jobs\Models\JobAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AttemptResultController
{
    public function complete(Request $request, string $id, AcceptResult $accept): JsonResponse
    {
        $data = $request->validate([
            'warning' => 'sometimes|in:INVALID_ICC',
            'lease_token' => 'required|string|max:128',
            'input_fingerprint' => 'required|regex:/^[0-9a-f]{64}$/D',
            'filename' => 'required|regex:/^[A-Za-z0-9_-][A-Za-z0-9_.-]{0,180}$/D',
            'sha256' => 'required|regex:/^[0-9a-f]{64}$/D',
            'bytes' => 'required|integer|between:1,220200960',
        ]);
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $key), 422);

        return response()->json(['receipt_id' => $accept->execute($id, $key, $data)], 202);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $attempt = JobAttempt::findOrFail($id);
        abort_unless(hash_equals($attempt->token_hash, hash('sha256', (string) $request->header('X-Lease-Token'))), 409);

        return response()->json([
            'status' => $attempt->status,
            'receipt_id' => DB::table('complete_receipts')->where('attempt_id', $id)->value('id'),
        ]);
    }
}
