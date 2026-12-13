<?php

namespace App\Modules\Library\Actions;

use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Library\Models\ImageAsset;

class CollectionQuality
{
    public function execute(string $owner, string $collection): array
    {
        $signals = app(AnalyzeCollection::class)->results($owner, $collection);
        $assets = ImageAsset::where('collection_id', $collection)->with('sourceFile')->get()->keyBy('id');
        $tags = [];
        $resolutions = [];
        $people = [];
        $peopleToReview = [];
        $checked = 0;
        foreach ($assets as $asset) {
            $size = $asset->sourceFile->width.' × '.$asset->sourceFile->height;
            $resolutions[$size] = 1 + ($resolutions[$size] ?? 0);
        }
        foreach ($signals['frames'] as $row) {
            $state = $row['person']['decision'];
            $people[$state] = 1 + ($people[$state] ?? 0);
            if ($state === 'needs_review') {
                $peopleToReview[] = ['asset' => $row['id'], 'name' => $row['name']];
            }
            if (isset($row['cv_quality'])) {
                $checked++;
            }
            foreach ((array) $row['coverage_tags'] as $field => $value) {
                $label = $field.' · '.$value;
                $tags[$label] = 1 + ($tags[$label] ?? 0);
            }
        }
        $items = DraftItem::where('collection_id', $collection)->whereIn('asset_id', $assets->modelKeys())->get();
        $generated = $items->filter(fn ($item) => $item->qa_state === 'outpaint_accepted' && $item->artifact_id)
            ->pluck('asset_id')
            ->unique()
            ->count();
        $byRun = $items->filter(fn ($item) => isset($item->transform_spec['generation_run_id']))
            ->groupBy(fn ($item) => $item->transform_spec['generation_run_id']);
        $pending = GenerationRun::whereIn('id', $byRun->keys())->where('state', 'candidate_ready')->orderBy('id')
            ->get(['id', 'draft_item_id'])->map(function ($run) use ($byRun, $assets) {
                $items = $byRun[$run->id];
                $item = $items->firstWhere('id', $run->draft_item_id) ?? $items->first();

                return ['asset' => $item->asset_id, 'name' => $assets[$item->asset_id]->original_name,
                    'draft' => $item->draft_id, 'item' => $item->id];
            });
        $exact = $assets->groupBy('source_file_id')->sum(fn ($group) => intdiv($group->count() * ($group->count() - 1), 2));

        return [
            'assets' => $assets->count(),
            'resolutions' => (object) $resolutions,
            'coverage' => (object) $tags,
            'people' => (object) $people,
            'people_to_review' => $peopleToReview,
            'quality_checked_assets' => $checked,
            'exact_pairs' => $exact,
            'similar_pairs' => collect($signals['duplicates'])->where('exact', false)->count(),
            'generated_assets' => $generated,
            'pending_generation_reviews' => $pending->count(),
            'pending_outpaints' => $pending,
        ];
    }
}
