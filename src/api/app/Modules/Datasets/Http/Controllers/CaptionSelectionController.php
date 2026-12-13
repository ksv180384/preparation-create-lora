<?php

namespace App\Modules\Datasets\Http\Controllers;

use App\Modules\Datasets\Actions\ResolveCaption;
use App\Modules\Datasets\Actions\SelectCaptions;
use App\Support\Idempotency\ExecuteIdempotentCommand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaptionSelectionController
{
    public function select(Request $request, string $draft, string $command, SelectCaptions $select, ExecuteIdempotentCommand $once): JsonResponse
    {
        $data = $request->validate(['expected_version' => 'required|integer|min:1', 'mode' => 'required|in:missing,automatic_only,selected_replace', 'item_ids' => 'required_if:mode,selected_replace|array|list|max:2000', 'item_ids.*' => 'uuid|distinct', 'replace_locked' => 'boolean', 'language' => 'in:en,ru']);
        $owner = $request->session()->get('owner_id');
        $run = fn () => response()->json(['data' => $select->execute($owner, $draft, $data, $command === 'generate')], $command === 'generate' ? 202 : 200);

        return $command === 'generate' ? $once->execute('caption-batch:'.$owner.':'.$draft, $request->header('Idempotency-Key'), $data, $run) : $run();
    }

    public function proposals(Request $request, string $draft, string $item, ResolveCaption $resolve): JsonResponse
    {
        return response()->json(['data' => $resolve->proposals($resolve->item($request->session()->get('owner_id'), $draft, $item))]);
    }

    public function resolve(Request $request, string $draft, string $item, string $proposal, ResolveCaption $resolve): JsonResponse
    {
        $data = $request->validate(['expected_version' => 'required|integer|min:1', 'decision' => 'required|in:apply,dismiss']);
        $resolve->resolve($resolve->item($request->session()->get('owner_id'), $draft, $item), $proposal, $data);

        return response()->json(['data' => true]);
    }
}
