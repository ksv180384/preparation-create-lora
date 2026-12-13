<?php

namespace App\Modules\Library\Actions;

use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Support\UserFacingHttpException;
use Illuminate\Support\Facades\DB;

class AnalyzeCollection
{
    public const ALGORITHMS = [
        'cv_embedding' => 'appearance-hsv-hog-148-v1',
        'cv_quality' => 'dhash64-laplacian-v1',
        'cv_yoloe' => 'yoloe26m-585f5ec9-vp237b9764-tiles640-v1',
        'cv_people' => 'nanodet-4b82da99-review-v3',
    ];

    public static function yoloeAvailable(): bool
    {
        return DB::table('studio_workers')->where('last_seen_at', '>=', now()->subMinute())->whereJsonContains('stages', 'cv_yoloe')->exists();
    }

    private function inputs(ImageAsset $asset, string $algorithm, ?string $domain): array
    {
        return [
            'asset_id' => $asset->id,
            'source_sha256' => $asset->sourceFile->sha256,
            'algorithm' => $algorithm,
            'domain' => $algorithm === self::ALGORITHMS['cv_yoloe'] ? null : $domain,
        ];
    }

    private function fingerprint(array $inputs): string
    {
        return hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR));
    }

    public function queue(string $owner, string $collection, string $stage, ?string $assetId = null): array
    {
        abort_unless(isset(self::ALGORITHMS[$stage]), 422);

        return DB::transaction(function () use ($owner, $collection, $stage, $assetId) {
            app(WorkQueue::class)->lock();
            $library = Collection::where('owner_id', $owner)->findOrFail($collection);
            if ($stage === 'cv_people' && strtolower(trim((string) $library->image_kind)) === '3d' && self::yoloeAvailable()) {
                $stage = 'cv_yoloe';
            }
            $assets = $library->assets()->with('sourceFile')->when($assetId, fn ($query) => $query->whereKey($assetId))->orderBy('id')->get();
            abort_if($assetId && $assets->isEmpty(), 404);
            $finished = DB::table('asset_analyses')->whereIn('asset_id', $assets->modelKeys())->where('stage', $stage)->pluck('fingerprint')->flip();
            $pending = JobItem::whereIn('job_id', DB::table('studio_jobs')->where('collection_id', $collection)->select('id'))
                ->where('stage', $stage)->when($assetId, fn ($query) => $query->where('inputs->asset_id', $assetId))->whereNotIn('status', ['succeeded', 'skipped', 'failed', 'cancelled'])->get()->keyBy(fn ($item) => $item->inputs['analysis_key']);
            $entries = [];
            $cached = 0;
            $running = 0;
            foreach ($assets as $asset) {
                $inputs = $this->inputs($asset, self::ALGORITHMS[$stage], $library->image_kind);
                $key = $this->fingerprint($inputs);
                $inputs['analysis_key'] = $key;
                if ($finished->has($key)) {
                    $cached++;

                    continue;
                }
                if ($pending->has($key)) {
                    $running++;

                    continue;
                }
                $entries[] = ['stage' => $stage, 'resource_class' => $stage === 'cv_quality' ? 'cpu' : 'gpu', 'inputs' => $inputs];
            }
            if ($entries && $stage === 'cv_yoloe') {
                throw_unless(self::yoloeAvailable(), UserFacingHttpException::class, 503, 'Обработчик YOLOE недоступен.');
            }
            $job = $entries ? app(CreateJob::class)->execute($collection, $entries) : null;

            return ['stage' => $stage, 'job_id' => $job?->id, 'queued' => count($entries), 'cached' => $cached, 'running' => $running];
        });
    }

    public function frame(string $owner, string $id, bool $start): array
    {
        $asset = ImageAsset::with('sourceFile')->whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->findOrFail($id);
        $stage = 'cv_yoloe';
        if ($start) {
            $this->queue($owner, $asset->collection_id, $stage, $id);
        }
        $key = $this->fingerprint($this->inputs($asset, self::ALGORITHMS[$stage], null));
        $task = DB::table('job_items')->where('stage', $stage)->where('inputs->analysis_key', $key)
            ->join('studio_jobs', 'studio_jobs.id', '=', 'job_items.job_id')
            ->orderByDesc('job_items.id')->first(['job_items.status', 'studio_jobs.control']);
        $result = DB::table('asset_analyses')->where(['asset_id' => $id, 'stage' => $stage, 'fingerprint' => $key])->value('result');
        $status = $task->status ?? 'idle';
        if ($task && in_array($task->control, ['paused', 'pause_requested'], true) && ! in_array($status, ['failed', 'cancelled', 'succeeded'], true)) {
            $status = 'paused';
        }

        return ['version' => $asset->refresh()->version, 'available' => self::yoloeAvailable(), 'status' => $result ? 'succeeded' : $status,
            'analysis_key' => $key, 'boxes' => $result ? json_decode($result, true, flags: JSON_THROW_ON_ERROR)['boxes'] : []];
    }

    public function results(string $owner, string $collection): array
    {
        $library = Collection::where('owner_id', $owner)->findOrFail($collection);
        $assets = $library->assets()->with('sourceFile')->orderBy('id')->get();
        $rows = DB::table('asset_analyses')->whereIn('asset_id', $assets->modelKeys())->orderBy('id')->get()->groupBy('asset_id');
        $people = app(PersonDecision::class)->forAssets($assets->modelKeys());
        $thumbnails = DB::table('asset_outputs')->whereIn('asset_id', $assets->modelKeys())->where('stage', 'thumbnail')->pluck('artifact_id', 'asset_id');
        $frames = [];
        $pairs = [];
        foreach ($assets as $asset) {
            $frame = [
                'id' => $asset->id,
                'name' => $asset->original_name, 'sha256' => $asset->sourceFile->sha256,
                'coverage_tags' => json_decode($asset->coverage_tags ?? '{}', false),
                'reference' => (bool) $asset->is_reference,
                'similarity_review' => $asset->similarity_review,
                'version' => $asset->version,
                'person' => $people[$asset->id],
                'thumbnail' => $thumbnails->get($asset->id),
            ];
            foreach ($rows->get($asset->id, collect()) as $row) {
                if ((self::ALGORITHMS[$row->stage] ?? null) !== $row->algorithm) {
                    continue;
                }
                $inputs = $this->inputs($asset, $row->algorithm, $library->image_kind);
                if (hash_equals($row->fingerprint, $this->fingerprint($inputs))) {
                    $frame[$row->stage] = json_decode($row->result, true, flags: JSON_THROW_ON_ERROR);
                    if ($row->stage === 'cv_yoloe') {
                        $frame['cv_yoloe']['analysis_key'] = $row->fingerprint;
                    }
                }
            }
            if (isset($frame['cv_yoloe'])) {
                $frame['cv_people'] = $frame['cv_yoloe'];
            }
            if (isset($frame['cv_quality'])) {
                foreach ($frames as $previous) {
                    if (! isset($previous['cv_quality'])) {
                        continue;
                    }
                    $distance = count_chars(hex2bin($frame['cv_quality']['dhash']) ^ hex2bin($previous['cv_quality']['dhash']), 1);
                    $bits = 0;
                    foreach ($distance as $byte => $count) {
                        $bits += substr_count(decbin($byte), '1') * $count;
                    }
                    $exact = $frame['sha256'] === $previous['sha256'];
                    if ($exact || $bits <= 5) {
                        $pairs[] = ['first' => $previous['id'], 'second' => $asset->id, 'distance' => $bits, 'exact' => $exact];
                    }
                }
            }
            $frames[] = $frame;
        }

        return ['yoloe_available' => self::yoloeAvailable(), 'frames' => app(CompareCharacter::class)->compare($frames, (string) $library->image_kind), 'duplicates' => $pairs];
    }
}
