<?php

namespace App\Modules\Library\Actions;

use App\Modules\Library\Jobs\VerifyUpload;
use App\Modules\Library\Models\ImportBatch;
use App\Modules\Library\Models\ImportItem;
use App\Support\Idempotency\IdempotencyConflict;
use App\Support\Storage\StudioStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceiveUpload
{
    public const MAX_BYTES = 50 * 1024 * 1024;

    public const MAX_PIXELS = 50000000;

    public function __construct(private StudioStorage $storage) {}

    public function checkSpace(int $bytes): void
    {
        $root = config('studio.storage_root');
        $free = is_dir($root) ? disk_free_space($root) : false;
        abort_if($free === false || $free < $bytes * 2 + 16 * 1024 * 1024, 507);
    }

    public function execute(ImportBatch $batch, string $key, UploadedFile $upload, bool $retry = false): ImportItem
    {
        $size = $upload->getSize();
        abort_if($size > self::MAX_BYTES, 413);
        $hash = hash_file('sha256', $upload->getPathname());

        return DB::transaction(function () use ($batch, $key, $upload, $size, $hash, $retry) {
            $item = ImportItem::where('batch_id', $batch->id)->where('upload_key', $key)->lockForUpdate()->firstOrFail();
            if ($item->sha256 !== null && $item->sha256 !== $hash) {
                throw new IdempotencyConflict;
            }
            if ($item->status !== 'pending' && ! ($retry && $item->status === 'failed')) {
                return $item;
            }
            if ($size !== $item->bytes || ! $size) {
                throw ValidationException::withMessages(['file' => 'Размер переданного файла отличается от заявленного.']);
            }
            $this->checkSpace($size);
            $item->sha256 = $hash;
            $path = $this->storage->prepare('staging', $item->stagingKey());
            $upload->move(dirname($path), basename($path));
            $item->message = null;
            $item->status = 'checking';
            $item->save();
            VerifyUpload::dispatch($item->id)->beforeCommit();

            return $item;
        });
    }
}
