<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Integrations\Models\GenerationRun;
use App\Modules\Jobs\Actions\ControlJob;
use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Jobs\Actions\WorkQueue;
use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobItem;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ReconcileGeneration
{
    private function ownedEntry(array $entry, string $id): bool
    {
        return ($entry[1] ?? null) === $id && ($entry[3]['client_id'] ?? null) === $id;
    }

    public function cancel(string $owner, string $id): GenerationRun
    {
        $run = DB::transaction(function () use ($owner, $id) {
            app(WorkQueue::class)->lock();
            $run = app(GenerateBackground::class)->owned($owner, $id);
            if (in_array($run->state, ['accepted', 'rejected', 'candidate_ready', 'failed', 'discarded', 'cancelled', 'cancel_pending'], true)) {
                return $run;
            }
            $job = Job::findOrFail($run->job_id);
            if (! in_array($job->status, ['failed', 'cancelled', 'completed', 'completed_with_errors'], true)) {
                app(ControlJob::class)->execute($owner, $job->id, 'cancel');

                return $run->refresh();
            }
            app(GenerateBackground::class)->change($run, 'cancel_pending', ['cancel_requested' => true]);

            return $run;
        });

        return $this->check($run);
    }

    public function check(GenerationRun $run): GenerationRun
    {
        if (! in_array($run->state, ['external_unknown', 'cancel_pending'], true)) {
            return $run;
        }
        $client = Http::baseUrl($run->base_url)->connectTimeout(3)->timeout(10)->withoutRedirecting();
        try {
            $record = $client->get('/history/'.$run->id)->throw()->json($run->id);
            if ($record && $this->ownedEntry($record['prompt'] ?? [], $run->id)) {
                return $this->terminal($run, ($record['status']['status_str'] ?? '') === 'success');
            }
            $queue = $client->get('/queue')->throw()->json();
            if (! $run->cancel_requested) {
                foreach (array_merge($queue['queue_running'] ?? [], $queue['queue_pending'] ?? []) as $entry) {
                    if ($this->ownedEntry($entry, $run->id) && $run->external_id === null) {
                        GenerationRun::whereKey($run->id)->whereNull('external_id')->update(['external_id' => $run->id]);
                    }
                }

                return $run->refresh();
            }
            foreach ($queue['queue_pending'] ?? [] as $entry) {
                if (! $this->ownedEntry($entry, $run->id)) {
                    continue;
                }
                $client->post('/queue', ['delete' => [$run->id]])->throw();
                $current = $client->get('/queue')->throw()->json();
                foreach (array_merge($current['queue_pending'] ?? [], $current['queue_running'] ?? []) as $item) {
                    if (($item[1] ?? null) === $run->id) {
                        return $run;
                    }
                }

                return $this->terminal($run, false);
            }
            foreach ($queue['queue_running'] ?? [] as $entry) {
                if ($this->ownedEntry($entry, $run->id)) {
                    $client->post('/api/jobs/'.$run->id.'/cancel')->throw();
                    break;
                }
            }
        } catch (ConnectionException|RequestException) {
            // Keep the reservation until completion or targeted cancellation is established.
        }

        return $run->refresh();
    }

    private function terminal(GenerationRun $observed, bool $success): GenerationRun
    {
        return DB::transaction(function () use ($observed, $success) {
            app(WorkQueue::class)->lock();
            $run = GenerationRun::lockForUpdate()->findOrFail($observed->id);
            if (! in_array($run->state, ['external_unknown', 'cancel_pending'], true)) {
                return $run;
            }
            DB::table('resource_leases')->where('state', 'uncertain')->where('attempt_id', $run->attempt_id)->update(['attempt_id' => null, 'state' => 'free']);
            $action = app(GenerateBackground::class);
            if ($run->cancel_requested || ! $success) {
                $action->change($run, $run->cancel_requested ? 'cancelled' : 'failed', ['external_id' => $run->id, 'error' => $run->cancel_requested ? null : 'COMFY_REMOTE_FAILED']);

                return $run;
            }
            $inputs = JobItem::where('job_id', $run->job_id)->firstOrFail()->inputs;
            $job = app(CreateJob::class)->execute($run->collection_id, [['stage' => 'comfy_recover', 'resource_class' => 'cpu', 'inputs' => $inputs]], $run->job_id);
            $action->change($run, 'recovering', ['external_id' => $run->id, 'job_id' => $job->id, 'error' => null]);

            return $run;
        });
    }
}
