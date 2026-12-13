<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Integrations\Actions\QueueLmRequest;
use App\Modules\Integrations\Actions\SelectVisionFrame;
use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GenerateAssetCaption
{
    private function asset(string $owner, string $id): ImageAsset
    {
        return ImageAsset::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))
            ->lockForUpdate()->findOrFail($id);
    }

    public function queue(string $owner, string $id, array $data): Job
    {
        return DB::transaction(function () use ($owner, $id, $data) {
            $asset = $this->asset($owner, $id);
            if (isset($data['frame_item_id'])) {
                $artifact = app(CaptionFrame::class)->verify($asset, $data);
                $frame = ['asset_id' => $id, 'artifact_id' => $artifact->id, 'storage_key' => $artifact->storage_key,
                    'image_sha256' => $artifact->sha256, 'frame_item_id' => $data['frame_item_id']];
            } else {
                VersionConflict::check($asset->frame_crop_version, $data['frame_crop_version']);
                $frame = app(SelectVisionFrame::class)->execute($owner, $asset->collection_id, $id);
            }

            return app(QueueLmRequest::class)->caption($owner, $asset->collection_id, $data, [
                ...$frame,
                'frame_crop' => isset($frame['frame_item_id']) ? null : $asset->frame_crop,
                'frame_crop_version' => $asset->frame_crop_version,
            ]);
        });
    }

    public function apply(string $owner, string $id, array $data): array
    {
        return DB::transaction(function () use ($owner, $id, $data) {
            $asset = $this->asset($owner, $id);
            if (array_key_exists('expected_caption_revision_id', $data)) {
                if ($asset->base_caption_revision_id !== $data['expected_caption_revision_id']) {
                    throw new VersionConflict($asset->version);
                }
            } else {
                VersionConflict::check($asset->version, $data['expected_version']);
            }
            $task = JobItem::where('job_id', $data['job_id'])->where('stage', 'lm_caption')
                ->where('inputs->asset_id', $id)->whereNotNull('inputs->frame_crop_version')->firstOrFail();
            $inputs = $task->inputs;
            if (isset($inputs['frame_item_id'])) {
                $actual = app(CaptionFrame::class)->selected($asset, $inputs['frame_item_id']);
                if ($actual->sha256 !== $inputs['image_sha256']) {
                    throw ValidationException::withMessages(['frame' => 'После запроса изображение изменилось. Получите описание нового кадра.']);
                }
            } else {
                $actual = app(SelectVisionFrame::class)->execute($owner, $asset->collection_id, $id);
                if ($inputs['frame_crop_version'] !== $asset->frame_crop_version || $actual['image_sha256'] !== $inputs['image_sha256']) {
                    throw ValidationException::withMessages(['frame' => 'Изображение или рамка изменились. Получите описание нового кадра.']);
                }
            }
            $raw = DB::table('lm_results')->where('item_id', $task->id)->firstOrFail(['attempt_id', 'result']);
            $result = json_decode($raw->result, true, flags: JSON_THROW_ON_ERROR);
            $revision = app(SaveCaption::class)->execute($asset, $asset->version, $result['caption'], 'generated', $task->input_fingerprint, [
                'attempt_id' => $raw->attempt_id, 'model' => $result['actual_model'],
                'artifact_id' => $inputs['artifact_id'], 'image_sha256' => $inputs['image_sha256'],
                'frame_item_id' => $inputs['frame_item_id'] ?? null,
                'frame_crop' => $inputs['frame_crop'], 'frame_crop_version' => $inputs['frame_crop_version'],
                'settings_version' => $inputs['settings_version'], 'prompt' => $inputs['policy'],
            ], replaceLocked: true);

            return [
                'caption_revision_id' => $revision->id,
                'text' => $revision->text,
                'version' => $asset->version + 1,
                'source' => 'generated',
                'locked' => false,
            ];
        });
    }
}
