<?php

use App\Http\Controllers\SessionController;
use App\Http\Controllers\StatusController;
use App\Http\Middleware\RequireLocalOwner;
use App\Modules\Datasets\Http\Controllers\CaptionSelectionController;
use App\Modules\Datasets\Http\Controllers\DraftCaptionController;
use App\Modules\Datasets\Http\Controllers\GenerateCaptionController;
use App\Modules\Datasets\Http\Controllers\GeometryController;
use App\Modules\Datasets\Http\Controllers\ManualDraftController;
use App\Modules\Datasets\Http\Controllers\PublicationController;
use App\Modules\Exports\Http\Controllers\ExportController;
use App\Modules\Integrations\Http\Controllers\ComfyController;
use App\Modules\Integrations\Http\Controllers\GenerationController;
use App\Modules\Integrations\Http\Controllers\LmStudioController;
use App\Modules\Jobs\Actions\AllocateResource;
use App\Modules\Jobs\Http\Controllers\JobControlController;
use App\Modules\Jobs\Http\Controllers\JobFeedController;
use App\Modules\Jobs\Http\Controllers\JobSnapshotController;
use App\Modules\Library\Http\Controllers\AnalysisController;
use App\Modules\Library\Http\Controllers\AssetCaptionController;
use App\Modules\Library\Http\Controllers\BulkCaptionController;
use App\Modules\Library\Http\Controllers\CollectionController;
use App\Modules\Library\Http\Controllers\FrameCropController;
use App\Modules\Library\Http\Controllers\GalleryController;
use App\Modules\Library\Http\Controllers\ImportController;
use App\Modules\Library\Http\Controllers\MediaController;
use App\Modules\Library\Http\Controllers\ProtectionController;
use App\Modules\Library\Http\Controllers\TrashImageController;
use App\Modules\Realtime\Http\Controllers\TicketController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('health', [StatusController::class, 'health']);
Route::middleware('web')->group(function () {
    Route::middleware(RequireLocalOwner::class)->controller(ComfyController::class)->group(function () {
        Route::match(['get', 'put'], 'integrations/comfy', 'settings');
        Route::post('integrations/comfy/check', 'check');
        Route::get('maintenance/comfy-files', 'files');
        Route::match(['get', 'delete'], 'maintenance/comfy-files/{area}/{name}', 'file')->whereIn('area', ['input', 'output']);
    });
    Route::middleware(RequireLocalOwner::class)->controller(DraftCaptionController::class)->group(function () {
        Route::get('drafts/{draft}/items/{item}/caption', 'show')->whereUuid(['draft', 'item']);
        Route::patch('drafts/{draft}/items/{item}/caption', 'update')->whereUuid(['draft', 'item']);
    });
    Route::middleware(RequireLocalOwner::class)->prefix('collections')->controller(CollectionController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->name('collections.store');
        Route::get('{id}', 'show')->whereUuid('id');
        Route::patch('{id}', ['uses' => 'update', 'operation' => 'edit'])->whereUuid('id');
        Route::delete('{id}', ['uses' => 'update', 'operation' => 'trash'])->whereUuid('id');
        Route::post('{id}/restore', ['uses' => 'update', 'operation' => 'restore'])->whereUuid('id');
    });
    Route::post('attempts/{id}/confirm-stopped', function (Request $request, string $id, AllocateResource $resources) {
        $request->validate(['confirmed' => 'accepted']);
        $resources->confirmStopped($request->session()->get('owner_id'), $id);

        return response()->noContent();
    })->whereUuid('id')->middleware(RequireLocalOwner::class);
    Route::middleware(RequireLocalOwner::class)->controller(ImportController::class)->group(function () {
        Route::post('collections/{id}/imports', 'create')->whereUuid('id');
        Route::get('imports/{id}', 'show')->whereUuid('id');
        Route::post('imports/{id}/files', 'upload')->whereUuid('id');
    });
    Route::get('collections/{id}/images', GalleryController::class)->whereUuid('id')->middleware(RequireLocalOwner::class);
    Route::get('collections/{id}/images/ids', [GalleryController::class, 'ids'])->whereUuid('id')->middleware(RequireLocalOwner::class);
    Route::post('collections/{id}/images/selection', [GalleryController::class, 'selection'])->whereUuid('id')->middleware(RequireLocalOwner::class);
    Route::middleware(RequireLocalOwner::class)->controller(AssetCaptionController::class)->group(function () {
        Route::get('images/{id}/caption', 'show')->whereUuid('id');
        Route::patch('images/{id}/caption', 'update')->whereUuid('id');
    });
    Route::delete('images/{id}', TrashImageController::class)->whereUuid('id')->middleware(RequireLocalOwner::class);
    Route::delete('images/{id}/permanent', [TrashImageController::class, 'destroy'])->whereUuid('id')->middleware(RequireLocalOwner::class);
    Route::post('images/{id}/restore', TrashImageController::class)->whereUuid('id')->middleware(RequireLocalOwner::class);
    Route::get('images/{id}', [AssetCaptionController::class, 'show'])->whereUuid('id')->middleware(RequireLocalOwner::class);
    Route::middleware(RequireLocalOwner::class)->controller(ManualDraftController::class)->group(function () {
        Route::get('trainer-profiles', 'profiles');
        Route::get('collections/{collection}/drafts', 'index')->whereUuid('collection');
        Route::post('collections/{collection}/drafts', 'create')->whereUuid('collection');
        Route::post('collections/{collection}/draft-options', 'options')->whereUuid('collection');
        Route::get('collections/{collection}/draft-options', 'preparedOptions')->whereUuid('collection');
        Route::delete('images/{id}/prepared-frames/{artifact}', 'deleteVariant')->whereUuid(['id', 'artifact']);
        Route::get('drafts/{draft}', 'show')->whereUuid('draft');
        Route::patch('drafts/{draft}/trigger', 'trigger')->whereUuid('draft');
        Route::post('drafts/{draft}/items', 'append')->whereUuid('draft');
        Route::patch('drafts/{draft}/items/{item}', 'update')->whereUuid(['draft', 'item']);
    });
    Route::middleware(RequireLocalOwner::class)->controller(GeometryController::class)->group(function () {
        Route::get('drafts/{draft}/items/{item}/outpaint', [GenerationController::class, 'latest'])->whereUuid(['draft', 'item']);
        Route::post('drafts/{draft}/items/{item}/outpaint', [GenerationController::class, 'create'])->whereUuid(['draft', 'item']);
        Route::post('generation-runs/{id}/{operation}', [GenerationController::class, 'reconcile'])->whereUuid('id')->whereIn('operation', ['reconcile', 'cancel']);
        Route::post('generation-runs/{id}/review', [GenerationController::class, 'review'])->whereUuid('id');
        Route::get('images/{id}/scene-removal', [GenerationController::class, 'sceneVariants'])->whereUuid('id');
        Route::post('images/{id}/scene-removal', [GenerationController::class, 'removePerson'])->whereUuid('id');
        Route::delete('images/{id}/scene-removal/{variant}', [GenerationController::class, 'deleteSceneVariant'])->whereUuid(['id', 'variant']);
        Route::get('generation-runs/{id}', [GenerationController::class, 'show'])->whereUuid('id');
        Route::get('images/{id}/frame-drafts', 'destinations')->whereUuid('id');
        Route::get('images/{id}/prepared-frames', 'preparedFrames')->whereUuid('id');
        Route::post('images/{id}/geometry-plan', 'framePlan')->whereUuid('id');
        Route::post('images/{id}/geometry-plan/confirm', 'framePlan')->whereUuid('id');
        Route::get('drafts/{draft}/items/{item}/trainer-preview', 'trainer')->whereUuid(['draft', 'item']);
        Route::post('drafts/{draft}/items/{item}/geometry-plan', 'plan')->whereUuid(['draft', 'item']);
        Route::post('drafts/{draft}/items/{item}/geometry-plan/confirm', 'plan')->whereUuid(['draft', 'item']);
        Route::patch('drafts/{draft}/items/{item}/geometry', 'update')->whereUuid(['draft', 'item']);
    });
    Route::middleware(RequireLocalOwner::class)->controller(PublicationController::class)->group(function () {
        Route::post('drafts/{draft}/publish', 'publish')->whereUuid('draft');
        Route::get('collections/{collection}/revisions', 'index')->whereUuid('collection');
        Route::delete('revisions/{revision}', 'remove')->whereUuid('revision');
        Route::post('revisions/{revision}/fork', 'fork')->whereUuid('revision');
        Route::post('drafts/{draft}/preflight', 'preflight')->whereUuid('draft');
    });
    Route::middleware(RequireLocalOwner::class)->controller(ExportController::class)->group(function () {
        Route::get('collections/{collection}/exports', 'index')->whereUuid('collection');
        Route::get('exports/{export}', 'show')->whereUuid('export');
        Route::post('exports/{export}/zip', 'zip')->whereUuid('export');
        Route::get('exports/{export}/download', 'download')->whereUuid('export');
        Route::post('revisions/{revision}/exports', 'create')->whereUuid('revision');
    });
    Route::middleware(RequireLocalOwner::class)->controller(LmStudioController::class)->group(function () {
        Route::post('collections/{collection}/lm-studio/vision', 'vision')->whereUuid('collection');
        Route::get('integrations/lm-studio/state', 'state');
        Route::get('integrations/lm-studio', 'show');
        Route::put('integrations/lm-studio', 'save');
        Route::post('collections/{collection}/lm-studio/check', 'check')->whereUuid('collection');
        Route::get('lm-requests/{job}', 'result')->whereUuid('job');
    });
    Route::middleware(RequireLocalOwner::class)->controller(GenerateCaptionController::class)->group(function () {
        Route::post('images/{id}/generate-caption', 'source')->whereUuid('id');
        Route::post('images/{id}/caption/apply', 'apply')->whereUuid('id');
        Route::post('drafts/{draft}/items/{item}/generate-caption', 'create')->whereUuid(['draft', 'item']);
    });
    Route::middleware(RequireLocalOwner::class)->controller(CaptionSelectionController::class)->group(function () {
        Route::post('drafts/{draft}/captions/{command}', 'select')->whereUuid('draft')->whereIn('command', ['preview', 'generate']);
        Route::get('drafts/{draft}/items/{item}/proposals', 'proposals')->whereUuid(['draft', 'item']);
        Route::post('drafts/{draft}/items/{item}/proposals/{proposal}', 'resolve')->whereUuid(['draft', 'item', 'proposal']);
    });
    Route::middleware(RequireLocalOwner::class)->controller(AnalysisController::class)->group(function () {
        Route::post('collections/{collection}/recommendations', 'recommend')->whereUuid('collection');
        Route::patch('images/{id}/coverage', 'coverage')->whereUuid('id');
        Route::patch('images/{id}/similarity', 'similarity')->whereUuid('id');
        Route::get('images/{id}/person-count', 'personCount')->whereUuid('id');
        Route::post('images/{id}/person-count', 'correct')->whereUuid('id');
        Route::post('images/{id}/person-count/undo', 'correct')->whereUuid('id');
        Route::match(['get', 'post'], 'images/{id}/analysis/yoloe', 'frame')->whereUuid('id');
        Route::post('images/{id}/analysis/yoloe-mask', 'mask')->whereUuid('id');
        Route::get('collections/{collection}/analysis', 'show')->whereUuid('collection');
        Route::post('collections/{collection}/analysis/{stage}', 'queue')->whereUuid('collection');
    });
    Route::put('images/{id}/frame-crop', FrameCropController::class)->whereUuid('id')->middleware(RequireLocalOwner::class);
    Route::middleware(RequireLocalOwner::class)->controller(ProtectionController::class)->group(function () {
        Route::get('images/{id}/protection', 'show')->whereUuid('id');
        Route::post('images/{id}/protection', 'save')->whereUuid('id');
        Route::post('images/{id}/protection/confirm', 'confirm')->whereUuid('id');
        Route::get('images/{id}/protection/mask', 'mask')->whereUuid('id');
    });
    Route::middleware(RequireLocalOwner::class)->controller(BulkCaptionController::class)->group(function () {
        Route::post('collections/{id}/caption-batches', 'preview')->whereUuid('id');
        Route::post('caption-batches/{id}/{command}', 'change')->whereUuid('id')->whereIn('command', ['apply', 'undo']);
    });
    Route::get('collections/{id}/quality', [GalleryController::class, 'quality'])->whereUuid('id')->middleware(RequireLocalOwner::class);
    Route::match(['get', 'post'], 'maintenance/retention', [StatusController::class, 'retention'])->middleware(RequireLocalOwner::class);
    Route::get('diagnostics', [StatusController::class, 'diagnostics'])->middleware(RequireLocalOwner::class);
    Route::get('jobs', JobFeedController::class)->middleware(RequireLocalOwner::class);
    Route::get('jobs/{id}', JobSnapshotController::class)->whereUuid('id')->middleware(RequireLocalOwner::class);
    Route::post('jobs/{id}/{command}', JobControlController::class)->whereUuid('id')->whereIn('command', ['pause', 'resume', 'cancel', 'retry-failed'])->middleware(RequireLocalOwner::class);
    Route::post('realtime/ticket', TicketController::class)->middleware(RequireLocalOwner::class);
    Route::get('media/{id}', MediaController::class)->whereUuid('id')->middleware(RequireLocalOwner::class);
    Route::get('bootstrap', [SessionController::class, 'open']);
    Route::post('bootstrap', [SessionController::class, 'open'])->middleware(RequireLocalOwner::class);
});
