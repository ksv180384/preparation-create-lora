<?php

namespace App\Modules\Jobs\Actions;

use App\Modules\Integrations\Actions\LmCircuit;
use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Jobs\Models\JobItem;
use App\Support\UserFacingHttpException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AllocateResource
{
    /** Called under the scheduler gate. Prefer the least recently served collection at equal priority. */
    public function next(array $stages, CarbonImmutable $now): ?JobItem
    {
        $stages = app(LmCircuit::class)->allowed($stages, $now);

        return JobItem::query()->select('job_items.*')
            ->join('studio_jobs as j', 'j.id', '=', 'job_items.job_id')
            ->leftJoin('collection_turns as turns', function ($join) {
                $join->on('turns.collection_id', '=', 'j.collection_id')->on('turns.resource_class', '=', 'job_items.resource_class');
            })->where('j.control', 'run')->whereIn('job_items.status', ['queued', 'retry_wait', 'waiting_resource'])
            ->whereIn('job_items.resource_class', DB::table('resource_leases')->where('state', 'free')->select('resource_class'))
            ->where(fn ($q) => $q->whereNull('inputs->asset_id')->orWhereNotIn('inputs->asset_id', DB::table('pending_image_deletions')->selectRaw('CAST(asset_id AS VARCHAR)')))
            ->whereIn('stage', $stages)->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', $now))
            ->orderByDesc('priority')->orderByRaw('COALESCE(turns.last_turn, 0)')->orderBy('j.created_at')->orderBy('j.id')->orderBy('sequence')->first();
    }

    public function acquire(JobItem $item, string $collection, string $attempt): void
    {
        $slot = DB::table('resource_leases')->where('resource_class', $item->resource_class)->where('state', 'free')->orderBy('slot')->firstOrFail();
        DB::table('resource_leases')->where('slot', $slot->slot)->update(['state' => 'active', 'attempt_id' => $attempt]);
        $turn = (int) DB::table('collection_turns')->max('last_turn') + 1;
        DB::table('collection_turns')->updateOrInsert(['resource_class' => $item->resource_class, 'collection_id' => $collection], ['last_turn' => $turn]);
    }

    public function release(string $attempt, bool $uncertain = false): bool
    {
        $q = DB::table('resource_leases')->where('attempt_id', $attempt)->where('state', 'active');
        $hold = $uncertain && (clone $q)->where('resource_class', 'gpu')->exists();
        $q->update($hold ? ['state' => 'uncertain'] : ['state' => 'free', 'attempt_id' => null]);

        return $hold;
    }

    public function confirmStopped(string $owner, string $attempt): void
    {
        DB::transaction(function () use ($owner, $attempt) {
            app(WorkQueue::class)->lock();
            $owned = DB::table('job_attempts as a')->join('job_items as i', 'i.id', '=', 'a.item_id')->join('studio_jobs as j', 'j.id', '=', 'i.job_id')->join('collections as c', 'c.id', '=', 'j.collection_id')->where('c.owner_id', $owner)->where('a.id', $attempt)->exists();
            abort_unless($owned, 404);
            throw_if(GenerationRun::where('attempt_id', $attempt)->whereIn('state', ['external_unknown', 'cancel_pending'])->exists(), UserFacingHttpException::class, 409, 'Сначала сверьте собственный запуск с ComfyUI.');
            abort_unless(DB::table('resource_leases')->where('attempt_id', $attempt)->where('state', 'uncertain')->update(['attempt_id' => null, 'state' => 'free']) === 1, 409);
        });
    }
}
