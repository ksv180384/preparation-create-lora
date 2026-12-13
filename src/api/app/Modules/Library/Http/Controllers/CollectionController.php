<?php

namespace App\Modules\Library\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Library\Actions\CreateCollection;
use App\Modules\Library\Actions\UpdateCollection;
use App\Modules\Library\Http\Requests\CollectionRequest;
use App\Modules\Library\Http\Resources\CollectionResource;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Support\Idempotency\ExecuteIdempotentCommand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CollectionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'state' => 'sometimes|in:active,archived,trash',
            'q' => 'nullable|string|max:255',
            'limit' => 'sometimes|integer|between:1,200',
            'cursor' => 'sometimes|string|max:2048',
        ]);
        $query = Collection::where('owner_id', $request->session()->get('owner_id'));
        match ($filters['state'] ?? 'active') {
            'trash' => $query->onlyTrashed(),
            'archived' => $query->whereNotNull('archived_at'),
            default => $query->whereNull('archived_at'),
        };
        if (isset($filters['q'])) {
            $query->whereLike('name', '%'.$filters['q'].'%');
        }
        $cover = ImageAsset::query()
            ->select('asset_outputs.artifact_id')
            ->join('asset_outputs', 'asset_outputs.asset_id', '=', 'image_assets.id')
            ->whereColumn('image_assets.collection_id', 'collections.id')
            ->whereNull('collections.deleted_at')
            ->where('asset_outputs.stage', 'thumbnail')
            ->whereNotNull('asset_outputs.artifact_id')
            ->orderByDesc('image_assets.created_at')
            ->orderByDesc('image_assets.id')
            ->limit(1);
        $page = $query->withCount('assets')
            ->addSelect(['cover_thumbnail_id' => $cover])
            ->orderBy('id')
            ->cursorPaginate((int) ($filters['limit'] ?? 100));

        return response()->json(['data' => CollectionResource::collection($page->items()), 'meta' => ['next_cursor' => $page->nextCursor()?->encode()]]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $collection = Collection::where('owner_id', $request->session()->get('owner_id'))->findOrFail($id);

        return $this->result($collection);
    }

    public function store(Request $request, CreateCollection $create, ExecuteIdempotentCommand $idempotency): JsonResponse
    {
        $owner = $request->session()->get('owner_id');
        $payload = $request->isJson()
            ? json_decode($request->getContent())
            : (object) $request->request->all();

        return $idempotency->execute(
            'collections.create:'.$owner,
            $request->header('Idempotency-Key'),
            $payload,
            fn () => $this->result($create->execute($owner, $request->validate(CollectionRequest::createRules())), 201),
        );
    }

    public function update(CollectionRequest $request, UpdateCollection $update, string $id): JsonResponse
    {
        return $this->result($update->execute(
            $request->session()->get('owner_id'),
            $id,
            $request->integer('expected_version'),
            $request->validated(),
            (string) $request->route()->getAction('operation'),
        ));
    }

    private function result(Collection $collection, int $status = 200): JsonResponse
    {
        return response()->json(['data' => new CollectionResource($collection), 'meta' => (object) []], $status);
    }
}
