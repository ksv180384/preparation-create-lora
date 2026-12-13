<?php

namespace App\Modules\Jobs\Http\Controllers;

use App\Modules\Jobs\Actions\RefreshJob;
use App\Modules\Jobs\Models\Job;
use App\Modules\Library\Models\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JobSnapshotController
{
    public function __invoke(Request $request, string $id, RefreshJob $refresh): JsonResponse
    {
        return DB::transaction(function () use ($request, $id, $refresh) {
            $job = Job::whereIn('collection_id', Collection::where('owner_id', $request->session()->get('owner_id'))->select('id'))->sharedLock()->findOrFail($id);
            $counts = $refresh->counts($job);
            $terminal = array_sum(array_intersect_key($counts, array_flip(['succeeded', 'failed', 'skipped', 'cancelled'])));

            return response()->json([
                'data' => [...$job->toArray(), 'counts' => $counts, 'terminal_items' => $terminal, 'percent' => round(100 * $terminal / $job->total_items), 'eta_seconds' => null],
                'meta' => (object) [],
            ]);
        });
    }
}
