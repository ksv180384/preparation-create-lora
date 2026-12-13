<?php

namespace App\Modules\Exports\Http\Controllers;

use App\Modules\Exports\Actions\QueueExport;
use App\Modules\Exports\Models\Export;
use App\Modules\Library\Models\Collection;
use App\Support\Storage\StudioStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportController
{
    public function index(Request $request, string $collection): JsonResponse
    {
        Collection::where('owner_id', $request->session()->get('owner_id'))->findOrFail($collection);
        $rows = Export::from('exports as e')->join('dataset_revisions as r', 'r.id', '=', 'e.revision_id')
            ->leftJoin('dataset_revision_removals as removed', 'removed.revision_id', '=', 'r.id')
            ->where('r.collection_id', $collection)->orderByDesc('e.created_at')->get([
                'e.*',
                'r.draft_id',
                'r.revision_number as number',
                'removed.removed_at as revision_removed_at',
            ]);

        return response()->json(['data' => $rows]);
    }

    public function show(Request $request, string $export): JsonResponse
    {
        return response()->json(['data' => $this->ownedExport($request, $export)]);
    }

    public function zip(Request $request, string $export, QueueExport $queue): JsonResponse
    {
        return response()->json(['data' => $queue->zip($request->session()->get('owner_id'), $export)], 202);
    }

    public function download(Request $request, string $export, StudioStorage $storage): BinaryFileResponse
    {
        $record = $this->ownedExport($request, $export);
        abort_unless($record->status === 'ready' && $record->format === 'zip', 409);
        $path = $storage->path('exports', $record->relative_path);
        abort_unless(is_file($path), 404);

        return response()->download($path, $record->relative_path, [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function create(Request $request, string $revision, QueueExport $queue): JsonResponse
    {
        $data = $request->validate(['format' => 'sometimes|required|in:folder,zip']);

        return response()->json(['data' => $queue->execute($request->session()->get('owner_id'), $revision, $data['format'] ?? 'folder')], 202);
    }

    private function ownedExport(Request $request, string $id): Export
    {
        $collections = Collection::where('owner_id', $request->session()->get('owner_id'))->select('id');

        return Export::whereHas('revision', fn ($query) => $query->whereIn('collection_id', $collections))->findOrFail($id);
    }
}
