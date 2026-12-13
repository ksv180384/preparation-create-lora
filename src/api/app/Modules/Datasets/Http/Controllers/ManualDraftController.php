<?php

namespace App\Modules\Datasets\Http\Controllers;

use App\Modules\Datasets\Actions\AssessDraftAssets;
use App\Modules\Datasets\Actions\BuildManualDraft;
use App\Modules\Datasets\Actions\DeletePreparedFrame;
use App\Modules\Datasets\Actions\DescribeDraftPreparation;
use App\Modules\Datasets\Actions\DraftFrameOptions;
use App\Modules\Datasets\Actions\SetDraftTrigger;
use App\Modules\Datasets\Actions\TrainerProfile;
use App\Modules\Datasets\Actions\TransformDraftItem;
use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Support\FailureMessage;
use App\Support\Idempotency\ExecuteIdempotentCommand;
use App\Support\UserFacingHttpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ManualDraftController
{
    public function trigger(Request $request, string $draft, SetDraftTrigger $set): JsonResponse
    {
        $data = $request->validate([
            'expected_version' => 'required|integer|min:1',
            'trigger' => ['present', 'nullable', 'string', 'max:80', 'regex:/^[\pL\pN_-]+$/uD'],
        ], ['trigger.regex' => 'Введите одно слово из букв, цифр, дефисов или подчёркиваний.']);
        $saved = $set->execute($request->session()->get('owner_id'), $draft, $data['expected_version'], $data['trigger']);

        return response()->json(['data' => $saved->only(['id', 'trigger', 'version'])]);
    }

    public function profiles(TrainerProfile $profiles): JsonResponse
    {
        return response()->json(['data' => $profiles->catalog()]);
    }

    public function create(Request $request, string $collection, BuildManualDraft $build, ExecuteIdempotentCommand $idempotency): JsonResponse
    {
        $data = $request->validate(['profile_id' => ['sometimes', 'string', Rule::in(app(TrainerProfile::class)->selectableIds())], 'name' => 'required|string|max:255', 'asset_ids' => 'required|array|list|min:1|max:2000', 'asset_ids.*' => 'required|uuid|distinct',
            'require_included' => 'sometimes|boolean', 'frames' => 'sometimes|array|list|max:2000'] + $this->frameRules('frames.*'));
        $owner = $request->session()->get('owner_id');

        return $idempotency->execute('manual-draft:'.$owner.':'.$collection, $request->header('Idempotency-Key'), $data, fn () => response()->json(['data' => $build->create($owner, $collection, $data['name'], $data['asset_ids'], $data['profile_id'] ?? TransformDraftItem::PROFILE, $data['frames'] ?? null, $data['require_included'] ?? false), 'meta' => (object) []], 201));
    }

    public function append(Request $request, string $draft, BuildManualDraft $build, ExecuteIdempotentCommand $idempotency): JsonResponse
    {
        $data = $request->validate($this->frameRules('frame'));
        $owner = $request->session()->get('owner_id');

        return $idempotency->execute(
            'append-frame:'.$owner.':'.$draft,
            $request->header('Idempotency-Key'),
            $data,
            fn () => response()->json(['data' => $build->append($owner, $draft, $data['frame'])], 201),
        );
    }

    private function frameRules(string $key): array
    {
        return [
            $key => 'required|array:asset_id,artifact,accept_candidate,source_item_id,caption_revision_id,workspace_crop_key',
            "$key.asset_id" => 'required|uuid|distinct',
            "$key.workspace_crop_key" => ['sometimes', 'string', 'size:64', 'regex:/^[0-9a-f]+$/', "prohibits:$key.artifact,$key.source_item_id,$key.accept_candidate"],
            "$key.source_item_id" => "required_with:$key.caption_revision_id|uuid",
            "$key.caption_revision_id" => "required_with:$key.source_item_id|uuid",
            "$key.artifact" => 'present|nullable|uuid',
            "$key.accept_candidate" => 'sometimes|boolean',
        ];
    }

    public function options(Request $request, string $collection, DraftFrameOptions $options): JsonResponse
    {
        Collection::where('owner_id', $request->session()->get('owner_id'))->findOrFail($collection);
        $data = $request->validate(['asset_ids' => 'required|array|list|min:1|max:2000', 'asset_ids.*' => 'required|uuid|distinct', 'for_inclusion' => 'sometimes|boolean']);
        $ids = $data['asset_ids'];
        $assets = ImageAsset::where('collection_id', $collection)->whereIn('id', $ids)->orderBy('original_name')->orderBy('id')->get();
        throw_unless($assets->count() === count($ids), UserFacingHttpException::class, 409, 'Список исходников изменился. Обновите галерею.');
        $frames = $options->workspaceFrames($assets);
        $crops = $frames->map(fn ($frame) => $frame['crop']);
        $variants = $options->variants($collection, $assets, $crops)->map(fn ($row) => Arr::except($row, ['spec', 'sha256', 'protection', 'caption_revision']))->groupBy('asset_id');
        $baseCaptions = DB::table('caption_revisions')->whereIn('id', $assets->pluck('base_caption_revision_id')->filter())->pluck('text', 'id');
        $thumbs = DB::table('asset_outputs')->whereIn('asset_id', $ids)->where('stage', 'thumbnail')->pluck('artifact_id', 'asset_id');
        $blocks = ($data['for_inclusion'] ?? false) ? app(AssessDraftAssets::class)->execute($assets->load('sourceFile'), false) : [];

        return response()->json(['data' => $assets->map(fn ($asset) => ['id' => $asset->id, 'name' => $asset->original_name, 'thumbnail' => $thumbs->get($asset->id),
            'caption' => $baseCaptions->get($asset->base_caption_revision_id, ''), 'variants' => $variants->get($asset->id, []),
            'mask_review' => $frames->get($asset->id)['review'] ?? null, 'technical_block' => $blocks[$asset->id] ?? null,
            'block_message' => FailureMessage::forCode($blocks[$asset->id] ?? null),
            'workspace_crop' => ($crop = $crops->get($asset->id)) ? Arr::except($crop, ['plan']) : null])]);
    }

    public function preparedOptions(Request $request, string $collection, DraftFrameOptions $options): JsonResponse
    {
        Collection::where('owner_id', $request->session()->get('owner_id'))->findOrFail($collection);
        $items = $options->singleItems($collection)->orderByDesc('included')->latest('updated_at')->orderByDesc('id')->get();
        $assets = ImageAsset::where('collection_id', $collection)->whereIn('id', $items->pluck('asset_id')->unique())
            ->orderBy('original_name')->orderBy('id')->get();
        $groups = $options->savedVariants($items, $options->variants($collection, $assets))
            ->unique(fn ($v) => $v['artifact'].':'.$v['caption_revision_id'])
            ->map(fn ($v) => Arr::except($v, ['spec', 'sha256', 'protection', 'caption_revision', 'caption_locked']))
            ->groupBy('asset_id');

        return response()->json(['data' => $assets->filter(fn ($asset) => $groups->has($asset->id))->values()
            ->map(fn ($asset) => ['id' => $asset->id, 'name' => $asset->original_name, 'thumbnail' => null,
                'caption' => '', 'variants' => $groups->get($asset->id)])]);
    }

    public function deleteVariant(Request $request, string $id, string $artifact, DeletePreparedFrame $delete): JsonResponse
    {
        return response()->json(['data' => ['retained' => $delete->execute($request->session()->get('owner_id'), $id, $artifact)]]);
    }

    public function index(Request $request, string $collection): JsonResponse
    {
        Collection::where('owner_id', $request->session()->get('owner_id'))->findOrFail($collection);

        $cover = DB::table('draft_items as item')
            ->join('asset_outputs as thumb', 'thumb.asset_id', '=', 'item.asset_id')
            ->whereColumn('item.draft_id', 'dataset_drafts.id')
            ->where('thumb.stage', 'thumbnail')
            ->orderByDesc('item.included')->orderBy('item.id')
            ->select('thumb.artifact_id')->limit(1);
        $drafts = DatasetDraft::where('collection_id', $collection);
        $asset = $request->validate(['asset_id' => 'sometimes|required|uuid'])['asset_id'] ?? null;
        if ($asset) {
            ImageAsset::where('collection_id', $collection)->findOrFail($asset);
            $drafts->select(['id', 'collection_id', 'name', 'profile_id', 'version'])
                ->with(['items' => fn ($query) => $query->where('asset_id', $asset)
                    ->select(['id', 'draft_id', 'version', 'artifact_id', 'included', 'transform_spec'])
                    ->addSelect(['caption' => CaptionRevision::select('text')->whereColumn('id', 'draft_items.active_caption_id')])]);
        }
        $drafts = $drafts->withCount('items')->addSelect(['cover_thumbnail_id' => $cover])
            ->latest('updated_at')->orderBy('id')->get();

        return response()->json(['data' => $drafts, 'meta' => (object) []]);
    }

    public function show(Request $request, string $draft): JsonResponse
    {
        $d = DatasetDraft::whereIn('collection_id', Collection::where('owner_id', $request->session()->get('owner_id'))->select('id'))->findOrFail($draft);
        $items = $d->items()->orderBy('id')->get();
        $assets = ImageAsset::withTrashed()->with('sourceFile')->whereIn('id', $items->pluck('asset_id'))->get();
        $blocks = app(AssessDraftAssets::class)->execute($assets, true);
        $byId = $assets->keyBy('id');
        $normalized = DB::table('asset_outputs')->whereIn('asset_id', $items->pluck('asset_id'))->where('stage', 'normalize')->pluck('artifact_id', 'asset_id');
        $remaining = app(DescribeDraftPreparation::class)->execute($items, $byId, $blocks, $normalized);
        $thumbnails = DB::table('asset_outputs')->whereIn('asset_id', $byId->keys())->where('stage', 'thumbnail')->pluck('artifact_id', 'asset_id');

        return response()->json(['data' => [...$d->toArray(), 'items' => $items->map(fn ($i) => [...$i->toArray(), 'name' => $byId[$i->asset_id]->original_name, 'normalized_id' => $normalized[$i->asset_id] ?? null,
            'thumbnail_id' => $thumbnails->get($i->asset_id), 'included' => $i->included && ! $blocks[$i->asset_id], 'technical_block' => $blocks[$i->asset_id], 'block_message' => FailureMessage::forCode($blocks[$i->asset_id]), 'remaining' => $remaining[$i->id]])], 'meta' => (object) []]);
    }

    public function update(Request $request, string $draft, string $item, BuildManualDraft $build): JsonResponse
    {
        $data = $request->validate(['expected_version' => 'required|integer|min:1', 'included' => 'required_without:pinned|boolean', 'pinned' => 'required_without:included|boolean']);

        return response()->json(['data' => $build->update($request->session()->get('owner_id'), $draft, $item, $data), 'meta' => (object) []]);
    }
}
