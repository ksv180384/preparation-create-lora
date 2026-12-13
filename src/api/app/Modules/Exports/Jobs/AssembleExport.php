<?php

namespace App\Modules\Exports\Jobs;

use App\Modules\Exports\Actions\BuildExport;
use App\Modules\Exports\Models\Export;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AssembleExport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public function __construct(public string $exportId) {}

    public function failed(?\Throwable $error): void
    {
        Export::whereKey($this->exportId)->where('status', 'pending')->update([
            'status' => 'failed',
            'error_code' => 'EXPORT_FAILED',
        ]);
    }

    public function handle(BuildExport $build): void
    {
        $source = Export::whereKey($this->exportId)->where('format', 'zip')->value('source_export_id');
        if ($source) {
            $build->execute($source);
        }
        $build->execute($this->exportId);
    }
}
