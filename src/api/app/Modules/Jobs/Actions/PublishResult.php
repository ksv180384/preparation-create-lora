<?php

namespace App\Modules\Jobs\Actions;

use App\Modules\Datasets\Actions\CaptionFrame;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Integrations\Actions\CleanComfySceneFiles;
use App\Modules\Integrations\Actions\GenerateBackground;
use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Integrations\Models\ResultQa;
use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobAttempt;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Models\ImageAsset;
use App\Support\Storage\StudioStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;

class PublishResult
{
    public function __construct(private StudioStorage $storage) {}

    public function execute(string $id): void
    {
        $receipt = DB::table('complete_receipts')->find($id);
        if (! $receipt instanceof stdClass || ! JobAttempt::whereKey($receipt->attempt_id)
            ->where('status', 'publishing')
            ->exists()) {
            return;
        }
        $key = $id.'/result.png';
        $final = $this->storage->prepare('artifacts', $key);
        $temp = null;
        try {
            if (is_file($final)) {
                $this->verify($final, $receipt);
            } else {
                $temp = $this->storage->prepare('staging', $id.'/'.Str::uuid().'.part');
                $this->copyAttempt($receipt, $temp);
                $this->verify($temp, $receipt);
                if (! chmod($temp, 0440)) {
                    throw new RuntimeException('Cannot protect staging file');
                }
            }
            DB::transaction(function () use ($id, $receipt, $temp, $key, $final) {
                app(WorkQueue::class)->lock();
                $attempt = JobAttempt::findOrFail($receipt->attempt_id);
                if ($attempt->status !== 'publishing') {
                    return;
                }
                $item = JobItem::findOrFail($attempt->item_id);
                $job = Job::findOrFail($item->job_id);
                abort_unless($item->status === 'publishing' && $job->control !== 'cancel_requested' && hash_equals($item->input_fingerprint, $receipt->input_fingerprint), 409);
                $run = null;
                $frame = null;
                if (in_array($item->stage, ['comfy_generate', 'comfy_recover'], true)) {
                    $run = GenerationRun::lockForUpdate()->findOrFail($item->inputs['run_id']);
                    $plan = $item->inputs['plan'];
                    $asset = ImageAsset::lockForUpdate()->find($item->inputs['asset_id']);
                    if ($run->scene_asset_id !== null) {
                        $dimensions = getimagesize($temp ?? $final);
                        $validTarget = $asset && $run->scene_asset_id === $asset->id && $asset->active_protection_id === $plan['protection_revision_id']
                            && $dimensions && [$dimensions[0], $dimensions[1]] === $plan['source']
                            && DB::table('asset_outputs')->where(['asset_id' => $asset->id, 'stage' => 'normalize', 'artifact_id' => $plan['normalized_id']])->exists();
                    } else {
                        $frame = DraftItem::lockForUpdate()->find($run->draft_item_id);
                        $validTarget = $asset && $frame && ($frame->transform_spec['generation_run_id'] ?? $run->id) === $run->id
                            && ($frame->transform_spec['plan']['key'] ?? null) === $run->plan_key && $frame->protection_revision_id === $plan['protection_revision_id'];
                    }
                    if ($run->state !== 'fetched' || $run->cancel_requested || ! $validTarget) {
                        app(GenerateBackground::class)->change($run, 'discarded');
                        $item->transition('failed');
                        $attempt->update(['status' => 'failed', 'failure_code' => 'STALE_RESULT']);
                        app(RefreshJob::class)->execute($job);

                        return;
                    }
                }
                if (! is_file($final) && ($temp === null || ! link($temp, $final))) {
                    throw new RuntimeException('Cannot install artifact');
                }
                DB::table('studio_artifacts')->insert([
                    'id' => $id,
                    'receipt_id' => $id,
                    'collection_id' => $job->collection_id,
                    'storage_key' => $key,
                    'sha256' => $receipt->sha256,
                    'bytes' => $receipt->bytes,
                    'mime' => 'image/png',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($run) {
                    $qa = $run->parameters['qa_report'] ?? null;
                    if ($frame && $qa) {
                        [$w,$h] = getimagesize($final);
                        DB::table('artifacts')->insert([
                            'id' => $id,
                            'storage_key' => $key,
                            'sha256' => $receipt->sha256,
                            'byte_size' => $receipt->bytes,
                            'width' => $w,
                            'height' => $h,
                            'input_fingerprint' => $item->input_fingerprint,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $checks = $qa['checks'];
                        $passed = hash_equals($receipt->sha256, $qa['sha256'])
                            && count($checks) === 4
                            && count(array_filter($checks, static fn ($value) => $value === true)) === 4;
                        ResultQa::create([
                            'run_id' => $run->id,
                            'artifact_id' => $id,
                            'protection_revision_id' => $frame->protection_revision_id,
                            'sha256' => $receipt->sha256,
                            'algorithm' => $qa['algorithm'],
                            'integrity_passed' => $passed,
                            'checks' => $checks,
                            'signals' => $qa['signals'],
                            'created_at' => now(),
                        ]);
                    }
                    app(GenerateBackground::class)->change($run, 'candidate_ready', ['artifact_id' => $id]);
                    if ($run->scene_asset_id !== null) {
                        DB::afterCommit(function () use ($attempt, $run) {
                            foreach (['comfy.png', 'result.png'] as $name) {
                                rescue(fn () => $this->storage->removeFile('attempts', $attempt->id.'/'.$name));
                            }
                            rescue(fn () => app(CleanComfySceneFiles::class)->execute($run));
                        });
                    }
                    if ($frame) {
                        app(CaptionFrame::class)->reviewPublished($frame, $receipt->sha256);
                        if ($frame->isDirty()) {
                            $frame->version++;
                            $frame->save();
                        }
                    }
                }
                $published = DB::table('asset_outputs')->where('item_id', $item->id)->update(['artifact_id' => $id, 'warning' => $receipt->warning]);
                if ($published && $item->stage === 'normalize') {
                    $frames = DraftItem::where('asset_id', $item->inputs['asset_id'])->whereNotNull('active_caption_id')
                        ->whereNull('transform_spec')->whereNull('artifact_id')->orderBy('id')->lockForUpdate()->get();
                    foreach ($frames as $plain) {
                        $plain->caption_image_sha256 ??= $receipt->sha256;
                        app(CaptionFrame::class)->reviewPublished($plain, $receipt->sha256);
                        if ($plain->isDirty()) {
                            $plain->version++;
                            $plain->save();
                        }
                    }
                }
                if (in_array($item->stage, ['normalize', 'transform'], true)) {
                    [$width, $height] = getimagesize($final);
                    DB::table('artifacts')->insert([
                        'id' => $id,
                        'storage_key' => $key,
                        'sha256' => $receipt->sha256,
                        'byte_size' => $receipt->bytes,
                        'width' => $width,
                        'height' => $height,
                        'input_fingerprint' => $item->input_fingerprint,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    if ($item->stage === 'transform') {
                        $target = DraftItem::lockForUpdate()->find($item->inputs['draft_item_id']);
                        if ($target && $target->transform_spec == $item->inputs['transform'] && $target->protection_revision_id === ($item->inputs['transform']['protection_revision_id'] ?? null)) {
                            if (DraftItem::geometryVerified($target->transform_spec, $target->protection_revision_id, [$width, $height])) {
                                $target->qa_state = 'geometry_verified';
                            }
                            $target->artifact_id = $id;
                            app(CaptionFrame::class)->reviewPublished($target, $receipt->sha256);
                            $target->version++;
                            $target->save();
                        }
                    }
                }
                $item->transition('succeeded');
                $attempt->update(['status' => 'succeeded']);
                app(RefreshJob::class)->execute($job);
            });
        } finally {
            if ($temp !== null && is_file($temp)) {
                unlink($temp);
            }
        }
    }

    private function copyAttempt(stdClass $receipt, string $temp): void
    {
        $key = $receipt->attempt_id.'/'.$receipt->filename;
        $path = $this->storage->path('attempts', $key);
        if (! is_file($path) || filesize($path) !== (int) $receipt->bytes) {
            throw new RuntimeException('Missing or incomplete attempt file');
        }
        $in = fopen($path, 'rb');
        if (! $in) {
            throw new RuntimeException('Cannot read attempt');
        }
        try {
            clearstatcache(true);
            $entry = lstat($this->storage->path('attempts', $key));
            $opened = fstat($in);
            if (! $entry || ! $opened || ($opened['mode'] & 0170000) !== 0100000 || $entry['ino'] !== $opened['ino'] || $entry['dev'] !== $opened['dev'] || $opened['nlink'] !== 1) {
                throw new RuntimeException('Invalid attempt file');
            }
            $out = fopen($temp, 'xb');
            if (! $out) {
                throw new RuntimeException('Cannot create staging file');
            }
            try {
                if (stream_copy_to_stream($in, $out, (int) $receipt->bytes + 1) !== (int) $receipt->bytes || ! fflush($out) || ! fsync($out)) {
                    throw new RuntimeException('Incomplete copy');
                }
            } finally {
                fclose($out);
            }
        } finally {
            fclose($in);
        }
    }

    private function verify(string $path, stdClass $receipt): void
    {
        clearstatcache(true, $path);
        $image = @getimagesize($path);
        if (filesize($path) !== (int) $receipt->bytes || hash_file('sha256', $path) !== $receipt->sha256 || ! $image || $image[2] !== IMAGETYPE_PNG || $image[0] * $image[1] > 50000000 || ! @imagecreatefrompng($path)) {
            throw new RuntimeException('Unexpected artifact hash, size or format');
        }
    }
}
