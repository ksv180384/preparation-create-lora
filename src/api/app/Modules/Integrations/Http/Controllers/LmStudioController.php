<?php

namespace App\Modules\Integrations\Http\Controllers;

use App\Modules\Integrations\Actions\ConfigureLmStudio;
use App\Modules\Integrations\Actions\LmCircuit;
use App\Modules\Integrations\Actions\QueueLmRequest;
use App\Modules\Integrations\Actions\SelectVisionFrame;
use App\Modules\Jobs\Models\Job;
use App\Modules\Jobs\Models\JobItem;
use App\Modules\Library\Models\Collection;
use App\Support\FailureMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LmStudioController
{
    public function show(Request $request, ConfigureLmStudio $settings): JsonResponse
    {
        return response()->json(['data' => $settings->show($request->session()->get('owner_id'))]);
    }

    public function save(Request $request, ConfigureLmStudio $settings): JsonResponse
    {
        $data = $request->validate([
            'expected_version' => 'required|integer|min:0',
            'base_url' => 'required|url:http,https|max:2000',
            'confirmed_external_url' => 'sometimes|nullable|string|max:2000',
            'native_url' => 'nullable|url:http,https|max:2000',
            'model' => 'required|string|max:255',
            'timeout' => 'integer|between:5,600',
            'token' => 'sometimes|nullable|string|max:4096',
        ]);

        return response()->json(['data' => $settings->save($request->session()->get('owner_id'), $data)]);
    }

    public function vision(Request $request, string $collection, QueueLmRequest $queue, SelectVisionFrame $frames): JsonResponse
    {
        $data = $request->validate(['asset_id' => 'required|uuid']);
        $owner = $request->session()->get('owner_id');
        $job = $queue->execute($owner, $collection, 'lm_vision', $frames->execute($owner, $collection, $data['asset_id']));

        return response()->json(['data' => ['id' => $job->id]], 202);
    }

    public function state(Request $request, LmCircuit $circuit): JsonResponse
    {
        return response()->json(['data' => $circuit->state($request->session()->get('owner_id'))]);
    }

    public function check(Request $request, string $collection, QueueLmRequest $queue): JsonResponse
    {
        Collection::where('owner_id', $request->session()->get('owner_id'))->findOrFail($collection);
        DB::table('lm_circuit')->where('id', 1)->where('paused', true)->update(['paused' => false, 'until' => now()]);

        return response()->json(['data' => ['id' => $queue->execute($request->session()->get('owner_id'), $collection, 'lm_check')->id]], 202);
    }

    public function result(Request $request, string $job, LmCircuit $circuit): JsonResponse
    {
        $owner = $request->session()->get('owner_id');
        $job = Job::whereIn('collection_id', Collection::where('owner_id', $owner)->select('id'))->findOrFail($job);
        $item = JobItem::where('job_id', $job->id)->where('stage', 'like', 'lm_%')->firstOrFail();
        $result = DB::table('lm_results')->where('item_id', $item->id)->value('result');
        $attempt = DB::table('job_attempts')->where('item_id', $item->id)->orderByDesc('number')->first();

        return response()->json(['data' => [
            'status' => $item->status,
            'gpu_wait_message' => $circuit->gpuWaitMessage($owner, $item),
            'error' => $attempt->failure_code ?? null,
            'error_message' => FailureMessage::forCode($attempt->failure_code ?? null),
            'result' => $result ? json_decode($result, true) : null,
        ]]);
    }
}
