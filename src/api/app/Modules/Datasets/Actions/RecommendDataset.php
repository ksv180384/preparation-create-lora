<?php

namespace App\Modules\Datasets\Actions;

use App\Modules\Datasets\Models\DatasetDraft;
use App\Modules\Library\Actions\AnalyzeCollection;
use App\Modules\Library\Models\ImageAsset;

class RecommendDataset
{
    public function execute(string $owner, string $collection, array $options): array
    {
        $signals = app(AnalyzeCollection::class)->results($owner, $collection);
        $assets = ImageAsset::where('collection_id', $collection)->with('sourceFile')->orderBy('id')->get()->keyBy('id');
        $blocks = app(AssessDraftAssets::class)->execute($assets, true);
        $pins = array_fill_keys($options['pinned'] ?? [], true);
        $omitted = [];
        if (isset($options['draft_id'])) {
            $items = DatasetDraft::where('collection_id', $collection)->findOrFail($options['draft_id'])->items()->get();
            foreach ($items as $item) {
                if ($item->pinned) {
                    $pins[$item->asset_id] = true;
                } if (! $item->included) {
                    $omitted[$item->asset_id] = true;
                }
            }
        }
        $candidates = [];
        $excluded = [];
        foreach ($signals['frames'] as $f) {
            $id = $f['id'];
            $asset = $assets[$id];
            $q = $f['cv_quality'] ?? null;
            $reason = $blocks[$id] ?? match (true) {
                isset($omitted[$id]) => 'Выключен в черновике',
                $asset->similarity_review === 'different' => 'Отмечен другой персонаж',
                ! $q => 'Ожидает проверки качества',default => null
            };
            if ($reason) {
                $excluded[$id] = $reason;

                continue;
            }
            $tags = json_decode($asset->coverage_tags ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $box = $f['cv_people']['boxes'][0]['box'] ?? null;
            if ($box && ! isset($tags['framing'])) {
                $fraction = ($box[2] - $box[0]) * ($box[3] - $box[1]);
                $tags['framing'] = $fraction > 0.6 ? 'крупно (CV)' : ($fraction > 0.23 ? 'средне (CV)' : 'мелко (CV)');
            }
            $tags['format'] = $q['width'] === $q['height'] ? 'квадрат' : ($q['width'] > $q['height'] ? 'горизонталь' : 'вертикаль');
            $features = [];
            foreach ($tags as $key => $value) {
                $features[] = $key.'='.$value;
            }
            sort($features, SORT_STRING);
            $candidates[$id] = ['id' => $id, 'pinned' => isset($pins[$id]), 'features' => $features, 'sharpness' => $q['sharpness'], 'pixels' => $q['width'] * $q['height']];
        }
        $similar = [];
        foreach ($signals['duplicates'] as $pair) {
            $similar[$pair['first']][$pair['second']] = true;
            $similar[$pair['second']][$pair['first']] = true;
        }
        $variants = [];
        foreach (['compact', 'balanced', 'diverse'] as $mode) {
            $variants[$mode] = $this->select($candidates, $excluded, $similar, $mode, $options['limit'] ?? count($candidates));
        }

        return ['revision' => 'coverage-v1', 'variants' => $variants];
    }

    private function select(array $pool, array $excluded, array $duplicates, string $mode, int $limit): array
    {
        $selected = [];
        $coverage = [];
        $explanations = $excluded;
        while ($pool && count($selected) < $limit) {
            $winner = null;
            $highest = null;
            $added = [];
            foreach ($pool as $id => $row) {
                $new = array_values(array_diff($row['features'], array_keys($coverage)));
                $gain = match ($mode) {
                    'balanced' => array_sum(array_map(fn ($tag) => max(0, 2 - ($coverage[$tag] ?? 0)), $row['features'])),
                    default => count($new)
                };
                if (! $row['pinned'] && $mode !== 'diverse' && ! $gain) {
                    continue;
                }
                $rank = [(int) $row['pinned'], $gain, $row['sharpness'], $row['pixels']];
                if ($highest === null || $rank > $highest) {
                    $winner = $id;
                    $highest = $rank;
                    $added = $new;
                }
            }
            if ($winner === null) {
                break;
            }
            $row = $pool[$winner];
            $selected[] = $winner;
            $explanations[$winner] = $row['pinned'] ? 'Закреплён вручную' : ($added ? 'Добавляет '.implode(', ', $added) : 'Дополнительный кадр в покрытой группе');
            foreach ($row['features'] as $tag) {
                $coverage[$tag] = 1 + ($coverage[$tag] ?? 0);
            }
            unset($pool[$winner]);
            foreach ($duplicates[$winner] ?? [] as $neighbor => $_) {
                if (isset($pool[$neighbor])) {
                    unset($pool[$neighbor]);
                    $explanations[$neighbor] = 'Пропущен как возможный дубль выбранного кадра';
                }
            }
        }
        foreach ($pool as $id => $row) {
            $explanations[$id] = count($selected) >= $limit ? 'Достигнут предел размера' : 'Категории уже покрыты';
        }

        return ['ids' => $selected, 'coverage' => $coverage, 'reasons' => $explanations];
    }
}
