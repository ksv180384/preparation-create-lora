<?php

namespace App\Modules\Library\Http\Controllers;

use App\Modules\Library\Models\ImageAsset;
use App\Support\Storage\StudioStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MediaController
{
    public function __invoke(Request $request, string $id, StudioStorage $storage): BinaryFileResponse
    {
        $owner = $request->session()->get('owner_id');
        $artifact = DB::table('studio_artifacts as a')->join('collections as c', 'c.id', '=', 'a.collection_id')->where('c.owner_id', $owner)->whereNull('c.deleted_at')->where('a.id', $id)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('asset_outputs as o')->join('image_assets as i', 'i.id', '=', 'o.asset_id')->whereColumn('o.artifact_id', 'a.id')->whereNotNull('i.deleted_at'))
            ->first(['a.storage_key', 'a.receipt_id']);
        if ($artifact) {
            $work = DB::table('complete_receipts as r')
                ->join('job_attempts as attempt', 'attempt.id', '=', 'r.attempt_id')
                ->join('job_items as task', 'task.id', '=', 'attempt.item_id')
                ->where('r.id', $artifact->receipt_id)
                ->whereIn('task.stage', ['transform', 'yoloe_mask', 'comfy_generate', 'comfy_recover'])
                ->value('task.inputs');
            if ($work !== null) {
                $inputs = json_decode($work, true, flags: JSON_THROW_ON_ERROR);
                abort_unless(ImageAsset::whereKey($inputs['asset_id'])->exists(), 404);
            }
            $file = $storage->path('artifacts', $artifact->storage_key);
            abort_unless(is_file($file), 404);

            return response()->download($file, 'result.png', ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        }
        $asset = ImageAsset::whereHas('collection', fn ($query) => $query->where('owner_id', $request->session()->get('owner_id')))->findOrFail($id);
        $source = $asset->sourceFile()->firstOrFail();
        abort_unless(str_starts_with($source->storage_key, 'originals/'), 404);
        $file = $storage->path('originals', substr($source->storage_key, strlen('originals/')));
        abort_unless(is_file($file), 404);

        return response()->download($file, 'original', ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
