<?php

namespace App\Modules\Integrations\Http\Controllers;

use App\Modules\Integrations\Actions\ComfyWorkflow;
use App\Modules\Integrations\Actions\UntrackedComfyFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ComfyController
{
    public function files(UntrackedComfyFiles $files): JsonResponse
    {
        return response()->json(['data' => $files->listing()])->header('Cache-Control', 'private, no-store');
    }

    public function file(Request $request, string $area, string $name, UntrackedComfyFiles $files): Response|BinaryFileResponse
    {
        $revision = $request->validate(['revision' => 'required|string|size:64'])['revision'];
        if ($request->isMethod('DELETE')) {
            $files->remove($area, $name, $revision);

            return response()->noContent();
        }

        return response()->file($files->path($area, $name, $revision), ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function settings(Request $r, ComfyWorkflow $action): JsonResponse
    {
        $owner = $r->session()->get('owner_id');
        if ($r->isMethod('GET')) {
            return response()->json(['data' => $action->settings($owner)]);
        }
        abort_if(array_diff(array_keys($r->all()), ['base_url', 'expected_version']) !== [], 422);

        return response()->json(['data' => $action->save($owner, $r->validate(['expected_version' => 'required|integer|min:0', 'base_url' => 'required|url|max:255']))]);
    }

    public function check(Request $r, ComfyWorkflow $action): JsonResponse
    {
        abort_if($r->all() !== [], 422);

        return response()->json(['data' => $action->check($action->settings($r->session()->get('owner_id'))['base_url'])]);
    }
}
