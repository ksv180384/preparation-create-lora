<?php

namespace App\Modules\Jobs\Http\Controllers;

use App\Modules\Jobs\Actions\EndAttempt;
use App\Modules\Jobs\Actions\WorkQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkerController
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate(['stages' => 'required|array|min:1|max:32', 'stages.*' => 'required|string|max:80']);
        $id = (string) Str::uuid();
        DB::table('studio_workers')->insert(['id' => $id, 'stages' => json_encode($data['stages'], JSON_THROW_ON_ERROR), 'last_seen_at' => now()]);

        return response()
            ->json(['worker_id' => $id, 'capabilities' => $data['stages'], 'server_time' => now()
                ->toISOString()]);
    }

    public function seen(string $id): Response
    {
        abort_unless(DB::table('studio_workers')->where('id', $id)->update(['last_seen_at' => now()]) === 1, 404);

        return response()->noContent();
    }

    public function claim(Request $request, WorkQueue $queue): JsonResponse|Response
    {
        $data = $request->validate([
            'worker_id' => 'required|uuid',
            'stages' => 'required|array|min:1|max:32',
            'stages.*' => 'string|max:80',
        ]);
        $work = $queue->claim($data['worker_id'], $data['stages']);

        return $work ? response()->json($work) : response()->noContent();
    }

    public function fail(Request $request, string $id, EndAttempt $end): Response
    {
        $data = $request->validate([
            'lease_token' => 'required|string|max:128',
            'code' => 'required|alpha_dash|max:64',
            'retryable' => 'required|boolean', 'retry_after' => 'nullable|integer|between:0,86400',
        ]);
        $end->fail($id, $data['lease_token'], $data['code'], $data['retryable'], $data['retry_after'] ?? 0);

        return response()->noContent();
    }

    public function heartbeat(Request $request, string $id, WorkQueue $queue): JsonResponse
    {
        $data = $request->validate(['lease_token' => 'required|string|max:128']);

        return response()->json($queue->heartbeat($id, $data['lease_token']));
    }
}
