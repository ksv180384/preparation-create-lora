<?php

namespace Tests\Feature\Jobs;

use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\Job;
use App\Modules\Library\Models\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait BuildsWork
{
    protected function job(int $count = 1, string $resource = 'cpu', ?string $collection = null): Job
    {
        return app(CreateJob::class)->execute($collection ?? Collection::factory()->create(['owner_id' => config('studio.owner_id')])->id, array_fill(0, $count, ['stage' => 'fixture', 'resource_class' => $resource, 'inputs' => []]));
    }

    protected function claim(): ?array
    {
        $worker = (string) Str::uuid();
        DB::table('studio_workers')->insert(['id' => $worker, 'stages' => '["fixture"]', 'last_seen_at' => now()]);

        return app(WorkQueue::class)->claim($worker, ['fixture']);
    }
}
