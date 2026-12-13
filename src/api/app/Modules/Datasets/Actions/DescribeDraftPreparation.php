<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Library\Models\ImageAsset;
use Illuminate\Support\Collection;

class DescribeDraftPreparation
{
    public function forGallery(string $collection, Collection $page): array
    {
        $items = DraftItem::where('collection_id', $collection)->whereIn('asset_id', $page->pluck('id'))
            ->with('draft:id,name,profile_id')->orderBy('id')->get();
        if ($items->isEmpty()) {
            return [];
        }

        $assets = ImageAsset::with('sourceFile')->whereKey($items->pluck('asset_id')->unique())->get()->keyBy('id');
        $items = $items->filter(fn (DraftItem $item) => $assets->has($item->asset_id));
        $remaining = $this->execute($items, $assets, app(AssessDraftAssets::class)->execute($assets, false), $page->pluck('normalized_id', 'id'));
        $byAsset = [];
        foreach ($items as $item) {
            $byAsset[$item->asset_id][] = [
                'draft_id' => $item->draft_id,
                'item_id' => $item->id,
                'name' => $item->draft->name,
                'profile_id' => $item->draft->profile_id ?? TransformDraftItem::PROFILE,
                'remaining' => $remaining[$item->id],
            ];
        }

        return $byAsset;
    }

    /** @param  Collection<int,DraftItem>  $items */
    public function execute(Collection $items, Collection $assets, array $blocks, Collection $normalized): array
    {
        if ($items->isEmpty()) {
            return [];
        }

        $runs = GenerationRun::whereIn('id', $items->pluck('transform_spec.generation_run_id')->filter()->unique())
            ->pluck('state', 'id');
        $captions = CaptionRevision::whereIn('id', $items->pluck('active_caption_id')->filter()->unique())
            ->pluck('text', 'id')->filter(fn (string $text) => trim($text) !== '');

        $remaining = [];
        foreach ($items as $item) {
            $asset = $assets->get($item->asset_id);
            $block = $blocks[$item->asset_id] ?? null;
            $geometry = $this->geometryStep($item, $asset->active_protection_id, $runs->get($item->transform_spec['generation_run_id'] ?? ''), $normalized->get($item->asset_id));
            $remaining[$item->id] = array_values(array_filter([
                $geometry,
                match ($block) {
                    null => null,
                    'PERSON_REVIEW_REQUIRED', 'MULTIPLE_PEOPLE', 'NO_PERSON' => 'check_people',
                    default => 'check_file',
                },
                ! $captions->has($item->active_caption_id ?? '') ? 'add_caption'
                    : ($item->caption_review_state === 'confirmed' ? null : 'confirm_caption'),
                $item->included ? null : 'include_frame',
            ]));
        }

        return $remaining;
    }

    private function geometryStep(DraftItem $item, ?string $protection, ?string $run, ?string $normalized): ?string
    {
        $spec = $item->transform_spec;
        $plan = $spec['plan'] ?? null;
        if ($item->protection_revision_id !== $protection || ($plan && ($plan['protection_revision_id'] ?? null) !== $protection)) {
            return 'prepare_frame';
        }
        if (($plan['kind'] ?? null) === 'canvas') {
            $proof = $spec['outpaint'] ?? [];
            if ($item->qa_state === 'outpaint_accepted' && $run === 'accepted' && $item->artifact_id
                && ($proof['artifact_id'] ?? null) === $item->artifact_id && ($proof['mask_revision_id'] ?? null) === $protection) {
                return null;
            }

            return match ($run) {
                'candidate_ready' => 'review_background',
                'queued', 'preparing', 'submitting', 'submitted', 'running', 'fetched', 'recovering' => 'generating_background',
                'external_unknown', 'cancel_pending' => 'check_generation',
                default => 'generate_background',
            };
        }

        $hasImage = $item->artifact_id || (! $spec && $normalized);

        return ! $hasImage || $item->qa_state === 'stale' ? 'prepare_frame' : null;
    }
}
