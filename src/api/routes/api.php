<?php

use App\Http\Controllers\StatusController;
use Illuminate\Support\Facades\Route;

Route::get('health', [StatusController::class, 'health']);
Route::middleware('web')->get('bootstrap', fn () => response()->json([
    'data' => ['capabilities' => ['health'], 'limits' => (object) []],
    'meta' => (object) [],
])->header('Cache-Control', 'no-store'));
