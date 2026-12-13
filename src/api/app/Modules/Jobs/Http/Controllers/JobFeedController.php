<?php

namespace App\Modules\Jobs\Http\Controllers;

use App\Modules\Jobs\Actions\SummarizeJobs;
use App\Modules\Jobs\Models\Job;
use App\Modules\Library\Models\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JobFeedController
{
    public function __invoke(Request $request): JsonResponse
    {
        $params = $request->validate(['watch' => 'sometimes|array|max:200', 'watch.*' => 'uuid', 'active' => 'sometimes|boolean']);

        return DB::transaction(function () use ($request, $params) {
            $owned = Collection::where('owner_id', $request->session()->get('owner_id'))->select('id');
            $query = Job::whereIn('collection_id', $owned);
            $terminal = ['completed', 'completed_with_errors', 'failed', 'cancelled'];
            $active = (clone $query)->whereNotIn('status', $terminal)->pluck('id');
            $visible = $active->merge($params['watch'] ?? []);
            if (! ($params['active'] ?? false)) {
                $visible = $visible->merge((clone $query)->latest('updated_at')->limit(100)->pluck('id'));
            }
            $jobs = $query->whereIn('id', $visible)->orderBy('id')->sharedLock()->get();
            $rows = app(SummarizeJobs::class)->execute($jobs);

            return response()->json(['data' => $rows, 'meta' => (object) []])->header('Cache-Control', 'private, no-store');
        });
    }
}
