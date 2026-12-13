<?php

namespace App\Modules\Library\Actions;

use App\Modules\Datasets\Actions\SaveCaption;
use App\Modules\Datasets\Models\CaptionRevision;
use App\Modules\Library\Models\ImageAsset;
use App\Modules\Library\Models\ImportBatch;
use App\Modules\Library\Models\ImportItem;
use App\Support\Storage\StudioStorage;
use Illuminate\Support\Facades\DB;

class ImportCaption
{
    public function read(ImportItem $item): void
    {
        if ($item->status !== 'checking') {
            return;
        }
        $path = app(StudioStorage::class)->path('staging', $item->stagingKey());
        $raw = $item->bytes <= 65536 ? file_get_contents($path) : false;
        $valid = is_string($raw) && hash('sha256', $raw) === $item->sha256 && mb_check_encoding($raw, 'UTF-8') && ! str_contains($raw, "\0");
        $text = $valid ? preg_replace('/^\xEF\xBB\xBF/', '', $raw) : null;
        $valid = $valid && trim((string) $text) !== '';
        ImportItem::whereKey($item->id)->where('status', 'checking')->update([
            'status' => $valid ? 'waiting_pair' : 'failed', 'caption_text' => $valid ? $text : null,
            'message' => $valid ? null : 'Нужен непустой TXT в UTF-8 размером до 64 КиБ.',
        ]);
        @unlink($path);
    }

    public function match(ImportItem $item): void
    {
        if (! $item->pair_key) {
            return;
        }
        DB::transaction(function () use ($item) {
            ImportBatch::lockForUpdate()->findOrFail($item->batch_id);
            $group = ImportItem::where('batch_id', $item->batch_id)->where('pair_key', $item->pair_key)->get();
            [$texts,$images] = $group->partition(fn ($entry) => $entry->isText());
            foreach ($texts as $sidecar) {
                if (! in_array($sidecar->status, ['waiting_pair', 'unmatched'], true)) {
                    continue;
                }
                if ($images->isEmpty() || ($images->count() === 1 && $images->first()->status === 'failed')) {
                    $sidecar->update(['status' => 'unmatched', 'message' => 'Нет принятого изображения с таким относительным путём.']);

                    continue;
                }
                if ($images->count() !== 1 || $texts->count() !== 1) {
                    $sidecar->update(['status' => 'conflict', 'message' => 'Несколько файлов соответствуют одной подписи.']);

                    continue;
                }
                $image = $images->first();
                if ($image->status !== 'ready') {
                    continue;
                }
                $asset = ImageAsset::withTrashed()->lockForUpdate()->findOrFail($image->asset_id);
                $previous = CaptionRevision::find($asset->base_caption_revision_id);
                if ($previous && $previous->text !== $sidecar->caption_text) {
                    $sidecar->update(['status' => 'conflict', 'asset_id' => $asset->id, 'message' => 'У изображения уже есть другая подпись. Сохранена текущая версия.']);

                    continue;
                }
                if (! $previous || ! $asset->base_caption_locked) {
                    app(SaveCaption::class)->execute($asset, $asset->version, $sidecar->caption_text, 'imported');
                }
                $sidecar->update(['status' => 'ready', 'asset_id' => $asset->id, 'message' => null]);
            }
        });
    }
}
