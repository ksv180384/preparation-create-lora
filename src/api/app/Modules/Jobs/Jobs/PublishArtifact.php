<?php

namespace App\Modules\Jobs\Jobs;

use App\Modules\Jobs\Actions\PublishResult;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PublishArtifact implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $receipt) {}

    public function handle(PublishResult $publish): void
    {
        $publish->execute($this->receipt);
    }
}
