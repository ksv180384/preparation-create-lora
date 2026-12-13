<?php

namespace App\Modules\Library\Actions;

use Illuminate\Support\Facades\DB;

class PersonDecision
{
    public function forAssets(array $ids): array
    {
        $signals = DB::table('asset_analyses')->whereIn('asset_id', $ids)->whereIn('stage', ['cv_people', 'cv_yoloe'])
            ->whereIn('algorithm', [AnalyzeCollection::ALGORITHMS['cv_people'], AnalyzeCollection::ALGORITHMS['cv_yoloe']])
            ->orderByRaw("CASE WHEN stage = 'cv_yoloe' THEN 1 ELSE 0 END")->orderBy('id')->get()->keyBy('asset_id');
        $manual = DB::table('person_review_events')->whereIn('asset_id', $ids)->orderBy('id')->get()->keyBy('asset_id');
        $decisions = [];
        foreach ($ids as $id) {
            $row = $signals->get($id);
            $review = $manual->get($id);
            $signal = $row ? json_decode($row->result, true, flags: JSON_THROW_ON_ERROR) : null;
            $detected = $signal['count'] ?? null;
            $count = $review->corrected_count ?? 1;
            $automatic = match (true) {
                ! $signal => 'unchecked',
                ($signal['ambiguous'] ?? false) || $signal['state'] === 'unknown' || $signal['confidence'] < 0.55 => 'needs_review',
                $signal['count'] >= 2 => 'MULTIPLE_PEOPLE',default => 'single',
            };
            $effective = $review?->corrected_count === null ? match (true) {
                $detected > 1, $automatic === 'single' => $automatic,
                default => 'unchecked',
            } : match (true) {
                $count >= 2 => 'MULTIPLE_PEOPLE',$count === 0 => 'NO_PERSON',default => 'single'
            };
            $decisions[$id] = [
                'automatic' => $automatic,
                'decision' => $effective,
                'count' => $count,
                'detected_count' => $detected,
                'reason' => $review?->reason,
                'corrected' => $review?->corrected_count !== null,
                'can_undo' => $review !== null && ! $review->undo,
            ];
        }

        return $decisions;
    }

    public static function block(string $state): ?string
    {
        return match ($state) {
            'MULTIPLE_PEOPLE','NO_PERSON' => $state,'needs_review' => 'PERSON_REVIEW_REQUIRED',default => null
        };
    }
}
