<?php

use App\Http\Controllers\StatusController;
use App\Modules\Integrations\Http\Controllers\GenerationController;
use App\Modules\Integrations\Http\Controllers\LmWorkerController;
use App\Modules\Jobs\Http\Controllers\AttemptResultController;
use App\Modules\Jobs\Http\Controllers\WorkerController;
use App\Modules\Library\Http\Controllers\AnalysisController;
use Illuminate\Support\Facades\Route;

Route::post('attempts/{id}/generation-progress', [GenerationController::class, 'progress'])->whereUuid('id');
Route::post('attempts/{id}/analysis-result', [AnalysisController::class, 'complete'])->whereUuid('id');

Route::post('attempts/{id}/complete', [AttemptResultController::class, 'complete'])->whereUuid('id');
Route::get('attempts/{id}', [AttemptResultController::class, 'show'])->whereUuid('id');
Route::get('attempts/{id}/lm-settings', [LmWorkerController::class, 'settings'])->whereUuid('id');
Route::get('lm-recovery', [LmWorkerController::class, 'recovery']);
Route::post('attempts/{id}/lm-idle', [LmWorkerController::class, 'idle'])->whereUuid('id');
Route::post('attempts/{id}/lm-result', [LmWorkerController::class, 'complete'])->whereUuid('id');
Route::get('ready', [StatusController::class, 'ready']);

Route::controller(WorkerController::class)->group(function () {
    Route::post('workers/register', 'register');
    Route::post('workers/{id}/heartbeat', 'seen')->whereUuid('id');
    Route::post('attempts/{id}/fail', 'fail')->whereUuid('id');
    Route::post('tasks/claim', 'claim');
    Route::post('attempts/{id}/heartbeat', 'heartbeat')->whereUuid('id');
});
