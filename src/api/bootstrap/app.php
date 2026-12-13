<?php

use App\Http\Controllers\StatusController;
use App\Http\Middleware\CorrelationId;
use App\Http\Middleware\RequireWorkerToken;
use App\Http\Middleware\VerifyLocalRequest;
use App\Support\Idempotency\IdempotencyConflict;
use App\Support\UserFacingHttpException;
use App\Support\VersionConflict;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::get('/ready', [StatusController::class, 'ready']);
            Route::prefix('internal')->middleware(RequireWorkerToken::class)->group(base_path('routes/internal.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(CorrelationId::class);
        $middleware->trimStrings(except: ['text', 'find', 'replace']);
        $middleware->web(replace: [PreventRequestForgery::class => VerifyLocalRequest::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (QueryException $error) {
            Log::channel('operations')->error('database.query_failed', ['sqlstate' => (string) $error->getCode(), 'correlation_id' => request()->attributes->get('correlation_id')]);

            return false;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'internal/*') || $request->expectsJson(),
        );
        $exceptions->render(function (Throwable $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*', 'internal/*')) {
                return null;
            }

            $status = match (true) {
                $exception instanceof ValidationException => 422,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };
            [$code, $message] = match ($status) {
                401 => ['UNAUTHENTICATED', 'Требуется авторизация.'],
                403 => ['FORBIDDEN', 'Доступ запрещён.'],
                404 => ['NOT_FOUND', 'Ресурс не найден.'],
                409 => $exception instanceof IdempotencyConflict
                    ? ['IDEMPOTENCY_CONFLICT', 'Ключ уже использован для другого запроса.']
                    : ['VERSION_CONFLICT', 'Версия изменилась.'],
                405 => ['METHOD_NOT_ALLOWED', 'Метод не поддерживается.'],
                413 => ['FILE_TOO_LARGE', 'Файл превышает лимит 50 МиБ.'],
                507 => ['DISK_FULL', 'Недостаточно места для оригиналов и временных копий. Освободите место и повторите загрузку.'],
                419 => ['SESSION_EXPIRED', 'Сессия истекла.'],
                422 => ['VALIDATION_ERROR', 'Проверьте введённые данные.'],
                503 => ['SERVICE_UNAVAILABLE', 'Сервис временно недоступен.'],
                default => ['REQUEST_FAILED', 'Не удалось выполнить запрос.'],
            };
            if ($exception instanceof UserFacingHttpException) {
                $message = $exception->getMessage();
            } elseif ($exception instanceof ValidationException) {
                $message = $exception->validator->errors()->first() ?: $message;
            }
            $id = $request->attributes->get('correlation_id') ?? (string) Str::uuid();

            return response()->json(['error' => [
                'code' => $code,
                'message_ru' => $message,
                'retryable' => $status >= 500,
                'action' => $status >= 500 ? 'Повторите запрос позже.' : 'Проверьте запрос.',
                'field_errors' => (object) ($exception instanceof ValidationException ? $exception->errors() : []),
                'correlation_id' => $id,
                ...($exception instanceof VersionConflict ? ['current_version' => $exception->currentVersion] : []),
            ]], $status, $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [])
                ->header('X-Correlation-Id', $id);
        });
    })->create();
