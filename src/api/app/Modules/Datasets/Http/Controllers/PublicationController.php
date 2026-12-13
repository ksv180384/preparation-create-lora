<?php

namespace App\Modules\Datasets\Http\Controllers;

use App\Modules\Datasets\Actions\ForkRevision;
use App\Modules\Datasets\Actions\PreflightDraft;
use App\Modules\Datasets\Actions\PublishDraft;
use App\Modules\Datasets\Actions\RemovePublishedRevision;
use App\Modules\Datasets\Models\DatasetRevision;
use App\Modules\Library\Models\Collection;
use App\Support\Idempotency\ExecuteIdempotentCommand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PublicationController
{
    public function publish(Request $request, string $draft, PublishDraft $publish): JsonResponse
    {
        $data = $request->validate([
            'expected_version' => 'required|integer|min:1',
            'hash' => 'required|string|size:64',
            'unsaved_edits' => 'required|boolean',
            'confirmed_warnings' => 'present|array',
            'confirmed_warnings.*' => 'string',
        ]);

        return response()->json(['data' => $publish->execute($request->session()->get('owner_id'), $draft, $data)], 201);
    }

    public function index(Request $request, string $collection): JsonResponse
    {
        Collection::where('owner_id', $request->session()->get('owner_id'))->findOrFail($collection);
        $rows = DatasetRevision::published()->where('collection_id', $collection)->withCount('items')->latest('revision_number')->get()->map(fn ($r) => [
            'id' => $r->id,
            'draft_id' => $r->draft_id,
            'number' => $r->revision_number,
            'published_at' => $r->published_at,
            'item_count' => $r->items_count,
            'has_base' => isset($r->frozen_settings['base_revision_id']),
            'name' => $r->frozen_settings['name'] ?? null,
            'diff' => $r->frozen_settings['diff'] ?? null,
        ]);

        return response()->json(['data' => $rows]);
    }

    public function remove(Request $request, string $revision, RemovePublishedRevision $remove): Response
    {
        $remove->execute($request->session()->get('owner_id'), $revision);

        return response()->noContent();
    }

    public function fork(Request $request, string $revision, ForkRevision $fork, ExecuteIdempotentCommand $idempotency): JsonResponse
    {
        $owner = $request->session()->get('owner_id');

        return $idempotency->execute('fork:'.$owner.':'.$revision, $request->header('Idempotency-Key'), [], fn () => response()->json(['data' => $fork->execute($owner, $revision)], 201));
    }

    public function preflight(Request $request, string $draft, PreflightDraft $check): JsonResponse
    {
        $data = $request->validate([
            'expected_version' => 'required|integer|min:1',
            'unsaved_edits' => 'required|boolean',
        ]);

        return response()->json(['data' => $check->execute($request->session()->get('owner_id'), $draft, $data['expected_version'], $data['unsaved_edits'])]);
    }
}
