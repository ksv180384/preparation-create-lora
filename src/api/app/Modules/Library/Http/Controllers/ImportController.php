<?php

namespace App\Modules\Library\Http\Controllers;

use App\Modules\Library\Actions\ReceiveUpload;
use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImportBatch;
use App\Modules\Library\Models\ImportItem;
use App\Support\Idempotency\ExecuteIdempotentCommand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ImportController
{
    public function create(Request $request, string $id, ReceiveUpload $receive, ExecuteIdempotentCommand $idempotency): JsonResponse
    {
        $owner = $request->session()->get('owner_id');
        Collection::where('owner_id', $owner)->findOrFail($id);
        $data = $request->validate(['files' => 'required|array|list|min:1|max:2000', 'files.*.upload_key' => 'required|uuid|distinct', 'files.*.relative_path' => 'required|string|max:1024', 'files.*.bytes' => 'required|integer|min:1']);
        foreach ($data['files'] as $file) {
            if ($file['bytes'] > ReceiveUpload::MAX_BYTES) {
                abort(413);
            }
            $path = $file['relative_path'];
            if (preg_match('~[\\\\\x00-\x1f:]~', $path) || array_intersect(explode('/', $path), ['', '.', '..']) || strlen(basename($path)) > 255) {
                throw ValidationException::withMessages(['files' => 'Недопустимый относительный путь файла.']);
            }
        }

        return $idempotency->execute('import.create:'.$owner.':'.$id, $request->header('Idempotency-Key'), $data, function () use ($receive, $id, $data) {
            $receive->checkSpace(array_sum(array_column($data['files'], 'bytes')));

            return DB::transaction(function () use ($id, $data) {
                $batch = ImportBatch::create(['collection_id' => $id]);
                foreach ($data['files'] as $file) {
                    ImportItem::create([...$file, 'batch_id' => $batch->id, 'pair_key' => ImportItem::pairKey($file['relative_path']), 'status' => 'pending']);
                }

                return response()->json(['data' => ['id' => $batch->id], 'meta' => (object) []], 201);
            });
        });
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $batch = ImportBatch::owned($id, $request->session()->get('owner_id'));

        return response()->json(['data' => [...$batch->toArray(), 'items' => ImportItem::where('batch_id', $id)->orderBy('id')->get()], 'meta' => (object) []]);
    }

    public function upload(Request $request, string $id, ReceiveUpload $receive): JsonResponse
    {
        $batch = ImportBatch::owned($id, $request->session()->get('owner_id'));
        $file = $request->file('file');
        abort_if($file instanceof UploadedFile && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true), 413);
        $data = $request->validate(['upload_key' => 'required|uuid', 'file' => 'required|file']);
        $item = $receive->execute($batch, $data['upload_key'], $data['file'], $request->boolean('retry'));

        return response()->json(['data' => ['id' => $item->id, 'upload_key' => $item->upload_key], 'meta' => (object) []], 202);
    }
}
