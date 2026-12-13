<?php

namespace App\Modules\Exports\Actions;

use App\Modules\Datasets\Models\DatasetRevision;
use App\Modules\Exports\Jobs\AssembleExport;
use App\Modules\Exports\Models\Export;
use App\Modules\Library\Models\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QueueExport
{
    public function zip(string $owner, string $id): Export
    {
        return DB::transaction(function () use ($owner, $id) {
            $source = Export::whereHas('revision', fn ($q) => $q->whereIn('collection_id', Collection::where('owner_id', $owner)->select('id')))->lockForUpdate()->findOrFail($id);
            abort_unless($source->status === 'ready' && $source->format === 'folder', 409);

            return $this->archive($source);
        });
    }

    public function execute(string $owner, string $revisionId, string $format = 'folder'): Export
    {
        return DB::transaction(function () use ($owner, $revisionId, $format) {
            $revision = DatasetRevision::published()
                ->whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))
                ->lockForUpdate()
                ->findOrFail($revisionId);
            abort_unless(isset($revision->frozen_settings['items']), 422);
            $folder = Export::where('revision_id', $revisionId)->where('format', 'folder')
                ->whereIn('status', ['pending', 'ready'])->lockForUpdate()->first();
            if (! $folder) {
                $folder = Export::create([
                    'revision_id' => $revisionId,
                    'revision_published_at' => $revision->published_at,
                    'root_id' => 'exports',
                    'format' => 'folder',
                    'status' => 'pending',
                    'manifest_hash' => $revision->manifest_hash,
                    'relative_path' => 'dataset-'.Str::uuid(),
                ]);
                AssembleExport::dispatch($folder->id)->afterCommit();
            }

            return $format === 'zip' ? $this->archive($folder) : $folder;
        });
    }

    private function archive(Export $source): Export
    {
        $previous = Export::where('source_export_id', $source->id)->whereIn('status', ['pending', 'ready'])->first();
        if ($previous) {
            return $previous;
        }
        $result = new Export([
            'revision_id' => $source->revision_id,
            'revision_published_at' => $source->revision_published_at,
            'root_id' => 'exports',
            'format' => 'zip',
            'status' => 'pending',
            'manifest_hash' => $source->manifest_hash,
            'relative_path' => 'dataset-'.Str::uuid().'.zip',
        ]);
        $result->source_export_id = $source->id;
        $result->save();
        AssembleExport::dispatch($result->id)->afterCommit();

        return $result;
    }
}
