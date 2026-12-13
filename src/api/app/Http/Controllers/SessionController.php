<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    public function open(Request $request): JsonResponse
    {
        if (! $request->session()->has('owner_id') || $request->isMethod('POST')) {
            $request->session()->regenerate(true);
            $request->session()->put('owner_id', config('studio.owner_id'));
        }

        return response()->json([
            'data' => ['capabilities' => ['health', 'collections', 'draft_captions'], 'limits' => (object) []],
            'meta' => (object) [],
        ])->header('Cache-Control', 'no-store');
    }
}
