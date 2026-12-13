<?php

namespace App\Modules\Library\Actions;

use App\Modules\Library\Models\Collection;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\ImportBatch;
use App\Modules\Library\Models\ImportItem;
use App\Support\Storage\StudioStorage;
use DomainException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class VerifyImage
{
    public function __construct(private StudioStorage $storage) {}

    public function execute(string $id): void
    {
        $item = ImportItem::findOrFail($id);
        if ($item->status !== 'checking') {
            return;
        }
        $path = $this->storage->path('staging', $item->stagingKey());
        if (! is_file($path)) {
            if ($item->fresh()?->status !== 'checking') {
                return;
            }
            throw new RuntimeException('Staging file missing');
        }
        try {
            [$mime,$width,$height] = $this->inspect($path, $item);
            DB::transaction(function () use ($item, $path, $mime, $width, $height) {
                $batch = ImportBatch::findOrFail($item->batch_id);
                Collection::withTrashed()->lockForUpdate()->findOrFail($batch->collection_id);
                $item = ImportItem::lockForUpdate()->findOrFail($item->id);
                if ($item->status !== 'checking') {
                    return;
                }
                $this->storage->lockContent($item->sha256);
                $source = app(RegisterSourceFile::class)->execute($item->sha256, $item->bytes, $mime, $width, $height);
                $target = $this->storage->prepare('originals', substr($source->storage_key, strlen('originals/')));
                if (! is_file($target) && ! @link($path, $target) && ! is_file($target)) {
                    throw new RuntimeException('Cannot install original');
                }
                if (hash_file('sha256', $target) !== $item->sha256) {
                    throw new RuntimeException('Original hash mismatch');
                }
                $asset = ImageAsset::where('collection_id', $batch->collection_id)->where('source_file_id', $source->id)->first();
                if (! $asset) {
                    $asset = new ImageAsset(['original_name' => basename($item->relative_path), 'relative_import_path' => $item->relative_path]);
                    $asset->source_file_id = $source->id;
                    $asset->collection_id = $batch->collection_id;
                    $asset->save();
                }
                app(ScheduleImageOutputs::class)->execute($asset);
                $item->update(['status' => 'ready', 'asset_id' => $asset->id]);
            });
        } catch (DomainException $e) {
            ImportItem::whereKey($id)->where('status', 'checking')->update(['status' => 'failed', 'message' => $e->getMessage()]);
        }
        @unlink($path);
    }

    public function checkDimensions(int $width, int $height): void
    {
        if ($width < 1 || $height < 1 || $width * $height > ReceiveUpload::MAX_PIXELS) {
            throw new DomainException('Недопустимый размер изображения. Допускается до 50 мегапикселей.');
        }
    }

    private function inspect(string $path, ImportItem $item): array
    {
        $ext = strtolower(pathinfo($item->relative_path, PATHINFO_EXTENSION));
        $expected = match ($ext) {
            'png' => 'image/png','jpg','jpeg' => 'image/jpeg','webp' => 'image/webp',default => null
        };
        $info = @getimagesize($path);
        if (! $expected || ! $info || $info['mime'] !== $expected || (new \finfo(FILEINFO_MIME_TYPE))->file($path) !== $expected) {
            throw new DomainException('Расширение и сигнатура должны соответствовать JPEG, PNG или WebP.');
        }
        $this->checkDimensions($info[0], $info[1]);
        $bytes = file_get_contents($path);
        if ($bytes === false || hash('sha256', $bytes) !== $item->sha256) {
            throw new DomainException('Контрольная сумма файла изменилась.');
        }
        if ($expected === 'image/webp' && substr($bytes, 12, 4) === 'VP8X' && (ord($bytes[20]) & 2)) {
            throw new DomainException('Анимированный WebP не поддерживается.');
        }
        if ($expected === 'image/png') {
            for ($offset = 8; $offset + 12 <= strlen($bytes);) {
                $length = unpack('Nsize', substr($bytes, $offset, 4))['size'];
                if (substr($bytes, $offset + 4, 4) === 'acTL') {
                    throw new DomainException('Анимированный PNG не поддерживается.');
                }
                $offset += 12 + $length;
            }
        }
        if (($expected === 'image/jpeg' && ! str_ends_with($bytes, "\xff\xd9")) || ! @imagecreatefromstring($bytes)) {
            throw new DomainException('Не удалось декодировать повреждённое изображение.');
        }

        return [$expected, $info[0], $info[1]];
    }
}
