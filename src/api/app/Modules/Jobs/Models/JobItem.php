<?php

namespace App\Modules\Jobs\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** @property array<string,mixed> $inputs */
class JobItem extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['inputs' => 'array', 'available_at' => 'immutable_datetime'];
    }

    public function transition(string $next): void
    {
        $allowed = match ($this->status) {
            'queued','retry_wait','waiting_resource' => ['running', 'cancelled', 'waiting_resource'],
            'running' => ['publishing', 'retry_wait', 'failed', 'cancelled'],
            'publishing' => ['succeeded', 'failed', 'cancelled'],
            default => [],
        };
        if (! in_array($next, $allowed, true)) {
            throw new ConflictHttpException('Invalid job item transition');
        }
        $this->update(['status' => $next]);
    }
}
