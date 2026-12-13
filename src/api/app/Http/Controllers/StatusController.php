<?php

namespace App\Http\Controllers;

use App\Modules\Jobs\Actions\CleanTemporaryData;
use App\Modules\Jobs\Actions\OperationalMetrics;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PDOException;

class StatusController extends Controller
{
    public function retention(Request $request, CleanTemporaryData $clean): JsonResponse
    {
        if ($request->isMethod('POST')) {
            $data = $request->validate(['hash' => 'required|string|size:64']);

            return response()->json(['data' => $clean->execute(true, $data['hash'])]);
        }

        return response()->json(['data' => $clean->execute()]);
    }

    public function diagnostics(Request $request, OperationalMetrics $metrics): JsonResponse
    {
        $response = response()->json(['data' => $metrics->snapshot()])->header('Cache-Control', 'no-store');
        if ($request->boolean('download')) {
            $response->header('Content-Disposition', 'attachment; filename="studio-diagnostics.json"');
        }

        return $response;
    }

    public function health(): JsonResponse
    {
        try {
            $response = Http::timeout(2)->get(config('studio.realtime_url').'/health');
            $realtimeReady = $response->successful() && $response->json('status') === 'ok';
        } catch (ConnectionException) {
            $realtimeReady = false;
        }

        return response()->json([
            'data' => [
                'database' => $this->databaseReady() ? 'available' : 'unavailable',
                'realtime' => $realtimeReady ? 'available' : 'unavailable',
            ],
            'meta' => ['checked_at' => now()->utc()->toIso8601String()],
        ])->header('Cache-Control', 'no-store');
    }

    public function ready(): JsonResponse
    {
        $ready = $this->databaseReady();

        return response()->json(['status' => $ready ? 'ready' : 'unavailable'], $ready ? 200 : 503);
    }

    private function databaseReady(): bool
    {
        try {
            DB::selectOne('select 1');

            return true;
        } catch (PDOException) {
            return false;
        }
    }
}
