<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Realtime\Actions\RecordEvent;
use App\Support\FailureMessage;
use App\Support\UserFacingHttpException;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BuildManualDraft
{
    public function create(
        string $owner,
        string $collection,
        string $name,
        array $ids,
        string $profile = TransformDraftItem::PROFILE,
        ?array $frames = null,
        bool $requireIncluded = false,
    ): DatasetDraft {
        return DB::transaction(function () use ($owner, $collection, $name, $ids, $profile, $frames, $requireIncluded) {
            if ($frames !== null) {
                throw_unless(count($frames) === count($ids) && collect($frames)->pluck('asset_id')->sort()->values()->all() === collect($ids)->sort()->values()->all(), UserFacingHttpException::class, 422, 'Выберите вариант для каждого исходника.');
                app(WorkQueue::class)->lock();
            }
            Collection::where('owner_id', $owner)->lockForUpdate()->findOrFail($collection);
            $settings = app(TrainerProfile::class)->freeze($profile);
            $draft = DatasetDraft::create([
                'collection_id' => $collection,
                'name' => $name,
                'profile_id' => $profile,
                'profile_revision' => $settings['trainer_profile']['revision'] ?? $settings['preparation_profile']['revision'] ?? '1',
                'settings_snapshot' => $settings,
            ]);
            $this->insertFrames($owner, $draft, $ids, $frames, $requireIncluded);

            return $draft->refresh();
        });
    }

    public function append(string $owner, string $draftId, array $frame): DraftItem
    {
        return DB::transaction(function () use ($owner, $draftId, $frame) {
            app(WorkQueue::class)->lock();
            $draft = DatasetDraft::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->findOrFail($draftId);
            $this->insertFrames($owner, $draft, [$frame['asset_id']], [$frame], true);
            $item = $draft->items()->where('asset_id', $frame['asset_id'])->sole();
            app(RecordEvent::class)->execute('draft.updated', 'draft', $draftId, $draft->refresh()->version, $draft->collection_id, ['item_id' => $item->id]);

            return $item;
        }, 3);
    }

    private function insertFrames(string $owner, DatasetDraft $draft, array $ids, ?array $frames, bool $requireIncluded): void
    {
        $collection = $draft->collection_id;
        $choices = collect($frames)->keyBy('asset_id');
        $assets = ImageAsset::where('collection_id', $collection)->whereIn('id', $ids)->with('sourceFile')->orderBy('id')->lockForUpdate()->get();
        abort_unless($assets->count() === count($ids), 422);
        if ($requireIncluded && $draft->items()->whereIn('asset_id', $ids)->exists()) {
            throw new UserFacingHttpException(409, 'Кадр уже есть в этом наборе. Обновите список, чтобы увидеть его состояние.');
        }
        $options = app(DraftFrameOptions::class);
        $cropIds = $choices->whereNotNull('workspace_crop_key')->keys()->flip();
        $framesByAsset = $cropIds->isEmpty() ? collect() : $options->workspaceFrames($assets->filter(fn ($asset) => $cropIds->has($asset->id)));
        $variants = $choices->isEmpty() ? collect() : $options->variants($collection, $assets);
        $sources = $choices->pluck('source_item_id')->filter();
        $saved = $sources->isEmpty() ? collect() : $options->savedVariants(
            $options->singleItems($collection)->whereKey($sources->all())->orderBy('id')->lockForUpdate()->get(),
            $variants,
        );
        $blocks = app(AssessDraftAssets::class)->execute($assets, true);
        foreach ($assets as $asset) {
            if ($requireIncluded && $blocks[$asset->id]) {
                throw ValidationException::withMessages(['included' => FailureMessage::forCode($blocks[$asset->id])]);
            }
            $item = new DraftItem(['collection_id' => $collection, 'draft_id' => $draft->id, 'asset_id' => $asset->id,
                'included' => $blocks[$asset->id] === null, 'pinned' => false]);
            $choice = $choices->get($asset->id);
            if (isset($choice['source_item_id'])) {
                $variant = $saved->get($choice['source_item_id']);
                throw_unless(
                    $variant && $variant['asset_id'] === $asset->id && $variant['artifact'] === $choice['artifact']
                    && $variant['caption_revision_id'] === $choice['caption_revision_id'],
                    UserFacingHttpException::class,
                    409,
                    'Готовый кадр или его описание изменились. Обновите список перед созданием набора.',
                );
                $this->applyVariant($owner, $asset, $item, $variant, false);

                continue;
            }
            if (isset($choice['artifact'])) {
                $variant = $variants->get($choice['artifact']);
                throw_unless($variant && $variant['asset_id'] === $asset->id && in_array($variant['status'], ['ready', 'stale', 'candidate'], true), UserFacingHttpException::class, 409, 'Выбранный вариант недоступен. Обновите список кадров.');
                $this->applyVariant($owner, $asset, $item, $variant, $choice['accept_candidate'] ?? false);

                continue;
            }
            $item->protection_revision_id = $asset->active_protection_id;
            $item->qa_state = $asset->active_protection_id ? 'stale' : 'not_run';
            $item->active_caption_id = $asset->base_caption_revision_id;
            $item->caption_locked = (bool) $asset->base_caption_locked;
            $item->caption_review_state = $item->active_caption_id ? 'confirmed' : 'missing';
            if ($item->active_caption_id) {
                $actual = app(CaptionFrame::class)->current($item);
                $caption = CaptionRevision::findOrFail($item->active_caption_id);
                $item->caption_image_sha256 = $caption->model_metadata['image_sha256'] ?? $actual?->sha256;
                if ($actual) {
                    $item->reviewCaptionForImage($actual->sha256);
                }
            }
            $item->save();
            if (isset($choice['workspace_crop_key'])) {
                $crop = $framesByAsset->get($asset->id)['crop'] ?? null;
                throw_unless(isset($crop['plan']) && $crop['key'] === $choice['workspace_crop_key'], UserFacingHttpException::class, 409, 'Рамка или маска изменилась. Обновите варианты кадра '.$asset->original_name.'.');
                app(PrepareGeometryPlan::class)->applyPlan($asset, $item->refresh(), $crop['plan']);
            }
        }
    }

    public function update(string $owner, string $draftId, string $itemId, array $data): DraftItem
    {
        return DB::transaction(function () use ($owner, $draftId, $itemId, $data) {
            $draft = DatasetDraft::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->findOrFail($draftId);
            $target = DraftItem::where('draft_id', $draftId)->findOrFail($itemId);
            $asset = ImageAsset::withTrashed()->with('sourceFile')->lockForUpdate()->findOrFail($target->asset_id);
            $item = DraftItem::lockForUpdate()->findOrFail($itemId);
            VersionConflict::check($item->version, $data['expected_version']);
            $reason = app(AssessDraftAssets::class)->execute(collect([$asset]), true)[$asset->id];
            if ($reason && ($data['included'] ?? false)) {
                throw ValidationException::withMessages(['included' => FailureMessage::forCode($reason)]);
            }
            $item->included = $reason ? false : ($data['included'] ?? $item->included);
            $item->pinned = $data['pinned'] ?? $item->pinned;
            $item->version++;
            $item->save();
            app(RecordEvent::class)->execute('draft.updated', 'draft', $draftId, $draft->refresh()->version, $draft->collection_id, ['item_id' => $itemId]);

            return $item;
        });
    }

    private function applyVariant(string $owner, ImageAsset $asset, DraftItem $item, array $variant, bool $accept): void
    {
        $spec = $variant['spec'];
        $qa = DraftItem::geometryVerified($spec, $variant['protection'], $variant['target']) ? 'geometry_verified' : ($variant['protection'] ? 'stale' : 'not_run');
        if ($variant['kind'] === 'canvas') {
            $spec['outpaint'] = app(ReviewOutpaint::class)->usePrepared($owner, $asset, $variant, $accept);
            $qa = 'outpaint_accepted';
        }
        $item->transform_spec = $spec;
        $item->artifact_id = $variant['artifact'];
        $item->protection_revision_id = $variant['protection'];
        $item->qa_state = $variant['status'] === 'stale' ? 'stale' : $qa;
        $caption = $variant['caption_revision'];
        $item->active_caption_id = $caption?->id;
        $item->caption_locked = $variant['caption_locked'] ?? ($caption && $caption->source !== 'generated');
        $item->caption_image_sha256 = $caption ? $variant['sha256'] : null;
        $item->caption_review_state = trim($caption->text ?? '') === '' ? 'missing' : 'confirmed';
        $item->save();
    }
}
