<?php

namespace App\Modules\Jobs\Actions;

use App\Support\FailureMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SummarizeJobs
{
    public function execute(Collection $jobs): array
    {
        $ids = $jobs->pluck('id');
        $items = DB::table('job_items')->whereIn('job_id', $ids)
            ->get(['job_id', 'stage', 'status', 'created_at', 'updated_at', 'inputs->asset_id as asset_id', 'inputs->plan->kind as plan_kind'])
            ->groupBy('job_id');
        $filesByJob = $items->map(fn ($entries) => $entries->whereNotNull('asset_id')->groupBy('asset_id'));
        $singleAssetIds = $filesByJob->filter(fn ($files) => $files->count() === 1)
            ->map(fn ($files) => $files->keys()->first());
        $assets = DB::table('image_assets')
            ->whereIn('collection_id', $jobs->pluck('collection_id')->unique())
            ->whereIn('id', $singleAssetIds->filter(fn ($id) => is_string($id) && Str::isUuid($id))->unique()->values())
            ->get(['id', 'collection_id', 'original_name'])
            ->keyBy('id');
        $errors = DB::table('job_attempts as a')->join('job_items as i', 'i.id', '=', 'a.item_id')
            ->whereIn('i.job_id', $ids)->where('i.status', 'failed')->whereColumn('a.number', 'i.attempt_count')
            ->selectRaw('i.job_id,a.failure_code,count(*) as amount')->groupBy('i.job_id', 'a.failure_code')->get()->groupBy('job_id');
        $names = DB::table('collections')->whereIn('id', $jobs->pluck('collection_id'))->pluck('name', 'id');
        $result = [];
        foreach ($jobs as $job) {
            $entries = $items->get($job->id, collect());
            $counts = $entries->countBy('status');
            $finished = $entries->whereIn('status', ['failed', 'succeeded', 'cancelled', 'skipped'])->count();
            $successful = $entries->where('status', 'succeeded');
            $elapsed = $successful->count() > 1 ? strtotime($successful->max('updated_at')) - strtotime($successful->min('updated_at')) : 0;
            $estimate = $job->status === 'running' && $elapsed > 0
                ? (int) ceil(($job->total_items - $finished) * $elapsed / ($successful->count() - 1)) : null;
            $files = $filesByJob->get($job->id, collect());
            $asset = $assets->get($singleAssetIds->get($job->id));
            $kinds = $entries->where('stage', 'comfy_generate')->pluck('plan_kind')->unique();
            $kind = $kinds->count() === 1 ? $kinds->first() : null;
            $failureCounts = $errors->get($job->id, collect())->pluck('amount', 'failure_code');
            $result[] = [...$job->toArray(), 'collection_name' => $names[$job->collection_id],
                'file_count' => $files->count(),
                'file_name' => $asset?->collection_id === $job->collection_id ? $asset->original_name : null,
                'generation_kind' => in_array($kind, ['canvas', 'scene_removal'], true) ? $kind : null,
                'counts' => (object) $counts->all(), 'terminal_items' => $finished,
                'percent' => $job->total_items > 0 ? (int) round(100 * $finished / $job->total_items) : null,
                'eta_seconds' => $estimate, 'completed_files' => $files->filter(fn ($file) => $file->every(fn ($i) => $i->status === 'succeeded'))->count(),
                'failed_files' => $files->filter(fn ($file) => $file->contains('status', 'failed'))->count(),
                'stages' => $entries->groupBy('stage')->map(fn ($group) => $group->countBy('status'))->all(),
                'errors' => (object) $failureCounts->all(),
                'error_messages' => (object) $failureCounts->map(fn ($count, $code) => FailureMessage::forCode((string) $code))->all()];
        }

        return $result;
    }
}
