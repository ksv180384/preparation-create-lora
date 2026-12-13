<?php

use App\Modules\Jobs\Actions\AllocateResource;
use App\Modules\Jobs\Actions\ControlJob;
use App\Modules\Jobs\Actions\CreateJob;
use App\Modules\Jobs\Actions\EndAttempt;
use App\Modules\Jobs\Actions\WorkQueue;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function expectProbe(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

expectProbe(DB::connection()->getDatabaseName() === 'pcl_076_evaluation', 'Use the isolated evaluation database.');
$mode = getenv('PROBE_MODE');
$statePath = config('studio.storage_root').'/staging/resume-probe.json';
$queue = app(WorkQueue::class);
$end = app(EndAttempt::class);
$stages = ['probe_gpu', 'lm_vision', 'probe_cpu'];
$owner = config('studio.owner_id');

if ($mode === 'prepare') {
    expectProbe(! file_exists($statePath), 'A probe is already armed.');
    $worker = (string) Str::uuid();
    DB::table('studio_workers')->insert([
        'id' => $worker,
        'stages' => json_encode($stages, JSON_THROW_ON_ERROR),
        'last_seen_at' => now(),
    ]);
    $jobs = [];
    foreach (['first', 'second', 'vision'] as $label) {
        $collection = (string) Str::uuid();
        DB::table('collections')->insert(['id' => $collection, 'owner_id' => $owner, 'name' => 'Resume '.$label]);
        $entry = ['stage' => $label === 'vision' ? 'lm_vision' : 'probe_gpu', 'resource_class' => 'gpu', 'inputs' => []];
        $jobs[$label] = app(CreateJob::class)->execute($collection, array_fill(0, 3, $entry))->id;
    }
    app(CreateJob::class)->execute($collection, [['stage' => 'probe_cpu', 'resource_class' => 'cpu', 'inputs' => []]]);
    foreach (['first', 'second', 'vision'] as $label) {
        $claim = $queue->claim($worker, ['probe_gpu', 'lm_vision']);
        expectProbe($claim && $claim['correlation_id'] === $jobs[$label], 'Collection fairness failed.');
        expectProbe($queue->claim($worker, ['lm_vision', 'probe_gpu']) === null, 'GPU claimed twice.');
        if ($label === 'first') {
            $cpu = $queue->claim($worker, ['probe_cpu']);
            expectProbe($cpu && $cpu['resource_class'] === 'cpu', 'CPU blocked behind GPU.');
            $end->fail($cpu['attempt_id'], $cpu['lease_token'], 'FIXTURE_FINISHED', false);
        }
        $end->fail($claim['attempt_id'], $claim['lease_token'], 'FIXTURE_FINISHED', false);
    }
    $claim = $queue->claim($worker, ['probe_gpu', 'lm_vision']);
    expectProbe($claim && $claim['correlation_id'] === $jobs['first'], 'Round-robin did not resume.');
    $state = ['worker' => $worker, 'claim' => $claim, 'jobs' => $jobs, 'last_beat' => time()];
    umask(0077);
    file_put_contents($statePath, json_encode($state, JSON_THROW_ON_ERROR), LOCK_EX);
    echo "ARMED: A, B, vision, A. Simultaneous GPU claims blocked, CPU served.\n";

    return;
}

$state = json_decode(file_get_contents($statePath), true, flags: JSON_THROW_ON_ERROR);
$claim = $state['claim'];
if ($mode === 'heartbeat') {
    $queue->heartbeat($claim['attempt_id'], $claim['lease_token']);
    $state['last_beat'] = time();
    file_put_contents($statePath, json_encode($state, JSON_THROW_ON_ERROR), LOCK_EX);
    echo "Heartbeat renewed\n";

    return;
}

expectProbe($mode === 'inspect', 'Unknown mode.');
$gap = time() - $state['last_beat'];
expectProbe($gap > 60, 'Lease interval has not elapsed.');
for ($index = 0; $index < 25; $index++) {
    expectProbe($queue->claim($state['worker'], ['probe_gpu', 'lm_vision']) === null, 'Blind GPU retry.');
}
expectProbe(DB::table('resource_leases')->where('slot', 'gpu-1')->value('state') === 'uncertain', 'Slot not held.');
expectProbe(DB::table('job_attempts')->where('item_id', $claim['item_id'])->count() === 1, 'Duplicate attempt.');
app(AllocateResource::class)->confirmStopped($owner, $claim['attempt_id']);
$next = $queue->claim($state['worker'], ['probe_gpu', 'lm_vision']);
expectProbe($next && $next['correlation_id'] === $state['jobs']['second'], 'Recovery did not respect collection order.');
$end->fail($next['attempt_id'], $next['lease_token'], 'FIXTURE_FINISHED', false);
foreach ($state['jobs'] as $id) {
    app(ControlJob::class)->execute($owner, $id, 'cancel');
}
unlink($statePath);
echo json_encode(['gap_seconds' => $gap, 'claims_while_uncertain' => 0, 'polls' => 25, 'attempts_for_expired_item' => 1, 'next_collection' => 'second']).PHP_EOL;
