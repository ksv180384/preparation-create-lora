<?php

namespace App\Modules\Library\Jobs;

use App\Modules\Library\Actions\ImportCaption;
use App\Modules\Library\Actions\VerifyImage;
use App\Modules\Library\Models\ImportItem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class VerifyUpload implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $itemId) {}

    public function handle(VerifyImage $verify): void
    {
        $item = ImportItem::findOrFail($this->itemId);
        $captions = app(ImportCaption::class);
        if ($item->isText()) {
            $captions->read($item);
        } else {
            $verify->execute($item->id);
        }
        $captions->match($item);
    }

    public function failed(?\Throwable $exception): void
    {
        ImportItem::whereKey($this->itemId)->where('status', 'checking')->update(['status' => 'failed', 'message' => 'Проверка прервана. Можно повторить загрузку.']);
    }
}
