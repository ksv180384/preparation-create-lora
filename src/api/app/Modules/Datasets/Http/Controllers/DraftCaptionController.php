<?php

namespace App\Modules\Datasets\Http\Controllers;

use App\Modules\Datasets\Actions\SaveCaption;
use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Datasets\Models\DraftItem;
use App\Modules\Library\Models\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DraftCaptionController
{
    public function show(Request $request, string $draft, string $item): JsonResponse
    {
        $target = $this->find($request, $draft, $item);
        $revision = $target->active_caption_id ? CaptionRevision::findOrFail($target->active_caption_id) : null;

        return $this->result($revision, $target->version, (bool) $target->caption_locked);
    }

    public function update(Request $request, string $draft, string $item, SaveCaption $save): JsonResponse
    {
        $target = $this->find($request, $draft, $item);
        $fields = $request->validate(['text' => ['present', 'nullable', 'string', 'max:65535'], 'expected_version' => 'required|integer|min:1']);
        $version = (int) $fields['expected_version'];
        $revision = $save->execute($target, $version, (string) $fields['text']);

        return $this->result($revision, $version + 1, true);
    }

    private function find(Request $request, string $draft, string $item): DraftItem
    {
        return DraftItem::where('draft_id', $draft)
            ->whereIn('collection_id', Collection::where('owner_id', $request->session()->get('owner_id'))->select('id'))
            ->findOrFail($item);
    }

    private function result(?CaptionRevision $revision, int $version, bool $locked): JsonResponse
    {
        return response()->json(['data' => [
            'revision_id' => $revision?->id, 'text' => $revision?->text, 'locked' => $locked, 'version' => $version,
            'from_source' => $revision !== null && $revision->draft_item_id === null,
        ], 'meta' => (object) []]);
    }
}
