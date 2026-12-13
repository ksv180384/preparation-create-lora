<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Library\Actions\PersonDecision;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;

class SelectCaptions
{
    public function execute(string $owner, string $draftId, array $data, bool $submit): array
    {
        return DB::transaction(function () use ($owner, $draftId, $data, $submit) {
            $draft = DatasetDraft::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->lockForUpdate()->findOrFail($draftId);
            VersionConflict::check($draft->version, $data['expected_version']);
            $items = $draft->items()->where('included', true)->orderBy('id')->get();
            $ids = $items->pluck('asset_id')->all();
            $people = app(PersonDecision::class)->forAssets($ids);
            $allowed = ImageAsset::whereIn('id', $ids)->pluck('id')->flip();
            $items = $items->filter(fn ($item) => $allowed->has($item->asset_id) && PersonDecision::block($people[$item->asset_id]['decision']) === null);
            $captions = CaptionRevision::whereIn('id', $items->pluck('active_caption_id'))->get()->keyBy('id');
            $chosen = $data['item_ids'] ?? [];
            abort_if(array_diff($chosen, $items->pluck('id')->all()) !== [], 422);
            $replace = $data['mode'] === 'selected_replace' && ($data['replace_locked'] ?? false);
            $rows = [];
            $jobs = [];
            foreach ($items as $item) {
                $caption = $captions->get($item->active_caption_id);
                $matches = match ($data['mode']) {
                    'missing' => trim($caption->text ?? '') === '',
                    'automatic_only' => $caption?->source === 'generated',
                    'selected_replace' => in_array($item->id, $chosen, true),
                    default => abort(422),
                };
                if (! $matches) {
                    continue;
                }
                $eligible = ! $item->caption_locked || $replace;
                $rows[] = ['item_id' => $item->id, 'locked' => (bool) $item->caption_locked, 'selected' => $eligible, 'version' => $item->version];
                if ($submit && $eligible) {
                    $jobs[] = app(GenerateDraftCaption::class)->execute($owner, $draftId, $item->id, [
                        'expected_version' => $item->version, 'language' => $data['language'] ?? 'en', 'goal' => $draft->goal ?? 'character', 'detail' => 'short', 'replace_locked' => $replace,
                    ])->id;
                }
            }

            return ['rows' => $rows, 'jobs' => $jobs];
        }, 3);
    }
}
