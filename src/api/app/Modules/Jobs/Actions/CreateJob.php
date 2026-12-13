<?php

namespace App\Modules\Jobs\Actions;

use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Realtime\Actions\RecordEvent;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CreateJob
{
    /** Entries are resolved by the stage owner before freezing the graph. */
    public function execute(string $collection, array $entries, ?string $parent = null): Job
    {
        if ($entries === []) {
            throw new InvalidArgumentException('Empty job graph');
        }

        return DB::transaction(function () use ($collection, $entries, $parent) {
            $job = Job::create([
                'collection_id' => $collection,
                'parent_id' => $parent,
                'total_items' => count($entries),
                'status' => 'queued',
                'control' => 'run',
                'version' => 1,
            ]);
            foreach (array_values($entries) as $sequence => $entry) {
                if (! in_array($entry['resource_class'], ['cpu', 'gpu'], true)) {
                    throw new InvalidArgumentException('Unknown resource class');
                }
                $inputs = $entry['inputs'];
                $item = JobItem::create([
                    'job_id' => $job->id,
                    'sequence' => $sequence,
                    'stage' => $entry['stage'],
                    'resource_class' => $entry['resource_class'],
                    'inputs' => $inputs,
                    'input_fingerprint' => hash('sha256', json_encode([$entry['stage'], $inputs], JSON_THROW_ON_ERROR)),
                    'priority' => $entry['priority'] ?? 0,
                    'status' => 'queued',
                ]);
                if (in_array($item->stage, ['normalize', 'thumbnail'], true) && isset($inputs['asset_id'])) {
                    DB::table('asset_outputs')->updateOrInsert(['asset_id' => $inputs['asset_id'], 'stage' => $item->stage], ['item_id' => $item->id, 'artifact_id' => null, 'warning' => null]);
                }
            }

            app(RecordEvent::class)->job($job, 0);

            return $job;
        });
    }
}
