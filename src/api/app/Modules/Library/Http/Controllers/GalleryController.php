<?php

namespace App\Modules\Library\Http\Controllers;

use App\Modules\Datasets\Actions\DescribeDraftPreparation;
use App\Modules\Library\Actions\CollectionQuality;
use App\Modules\Library\Actions\GalleryQuery;
use App\Modules\Library\Models\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GalleryController
{
    public function ids(Request $request, string $id, GalleryQuery $gallery): JsonResponse
    {
        Collection::where('owner_id', $request->session()->get('owner_id'))->findOrFail($id);
        $filters = $request->validate([...GalleryQuery::FILTERS, 'sort' => GalleryQuery::SORT]);
        $ids = $gallery->ordered($id, $filters)->pluck('id');

        return response()->json(['data' => $ids]);
    }

    public function quality(Request $request, string $id, CollectionQuality $quality): JsonResponse
    {
        return response()->json(['data' => $quality->execute($request->session()->get('owner_id'), $id)]);
    }

    public function selection(Request $request, string $id, GalleryQuery $gallery): JsonResponse
    {
        Collection::where('owner_id', $request->session()->get('owner_id'))->findOrFail($id);
        $data = $request->validate([
            'asset_ids' => 'required|array|list|min:1|max:500',
            'asset_ids.*' => 'required|uuid',
        ]);
        $frames = $gallery->filtered($id, [])
            ->whereIn('id', $data['asset_ids'])
            ->get(['id', 'original_name', 'version']);

        return response()->json(['data' => $frames]);
    }

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $collection = Collection::where('owner_id', $request->session()->get('owner_id'))->findOrFail($id);
        $data = $request->validate([
            ...GalleryQuery::FILTERS,
            'sort' => GalleryQuery::SORT, 'limit' => 'sometimes|integer|between:1,200', 'cursor' => 'sometimes|string|max:2048',
        ]);
        $query = app(GalleryQuery::class)->ordered($id, $data);
        $total = (clone $query)->count();
        $page = $query->cursorPaginate($data['limit'] ?? 60);

        $preparation = ($data['state'] ?? 'active') === 'trash' ? []
            : app(DescribeDraftPreparation::class)->forGallery($id, collect($page->items()));
        foreach ($page->items() as $image) {
            $image->draft_preparation = $preparation[$image->id] ?? [];
            $image->frame_crop = $image->frame_crop === null ? null : json_decode($image->frame_crop, true, flags: JSON_THROW_ON_ERROR);
        }

        return response()->json(['data' => $page->items(), 'meta' => ['name' => $collection->name, 'total' => $total, 'next_cursor' => $page->nextCursor()?->encode()]]);
    }
}
