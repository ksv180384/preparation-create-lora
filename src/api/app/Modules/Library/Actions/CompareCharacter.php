<?php

namespace App\Modules\Library\Actions;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Support\VersionConflict;
use Illuminate\Support\Facades\DB;

class CompareCharacter
{
    public function mark(string $owner, string $id, array $data): void
    {
        DB::transaction(function () use ($owner, $id, $data) {
            $asset = ImageAsset::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->lockForUpdate()->findOrFail($id);
            VersionConflict::check($asset->version, $data['expected_version']);
            if (array_key_exists('reference', $data)) {
                $asset->is_reference = $data['reference'];
            }
            if (array_key_exists('verdict', $data)) {
                $asset->similarity_review = $data['verdict'];
            }
            if (isset($data['tags'])) {
                $asset->coverage_tags = json_encode($data['tags'], JSON_THROW_ON_ERROR);
            }
            $asset->version++;
            $asset->save();
        });
    }

    public function compare(array $frames, string $domain): array
    {
        $refs = array_filter($frames, fn ($f) => $f['reference'] && isset($f['cv_embedding']));
        foreach ($frames as &$frame) {
            $best = null;
            foreach ($refs as $ref) {
                if ($ref['id'] === $frame['id'] || ! isset($frame['cv_embedding'])) {
                    continue;
                }
                $a = $frame['cv_embedding'];
                $b = $ref['cv_embedding'];
                $kind = ! empty($a['face']) && ! empty($b['face']) ? 'face' : 'image';
                $score = 0;
                foreach ($a[$kind] as $i => $v) {
                    $score += $v * $b[$kind][$i];
                }
                if ($best === null || $score > $best['score']) {
                    $threshold = match (strtolower($domain)) {
                        'photo','фото' => 0.80,'anime','аниме' => 0.88,'3d' => 0.85,default => 0.82
                    };
                    $best = ['id' => $ref['id'], 'score' => round($score, 4), 'kind' => $kind, 'suspect' => $score < $threshold];
                }
            }
            $frame['similarity'] = $best;
            unset($frame['cv_embedding']);
        }
        unset($frame);

        return $frames;
    }
}
