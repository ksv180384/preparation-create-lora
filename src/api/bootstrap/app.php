<?php

use App\Http\Controllers\StatusController;
use App\Http\Middleware\CorrelationId;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        then: fn () => Route::get('/ready', [StatusController::class, 'ready']),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(CorrelationId::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (Throwable $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = match (true) {
                $exception instanceof ValidationException => 422,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };
            [$code, $message] = match ($status) {
                403 => ['FORBIDDEN', 'Доступ запрещён.'],
                404 => ['NOT_FOUND', 'Ресурс не найден.'],
                405 => ['METHOD_NOT_ALLOWED', 'Метод не поддерживается.'],
                419 => ['SESSION_EXPIRED', 'Сессия истекла.'],
                422 => ['VALIDATION_ERROR', 'Проверьте введённые данные.'],
                503 => ['SERVICE_UNAVAILABLE', 'Сервис временно недоступен.'],
                default => ['REQUEST_FAILED', 'Не удалось выполнить запрос.'],
            };
            $id = $request->attributes->get('correlation_id') ?? (string) Str::uuid();

            return response()->json(['error' => [
                'code' => $code,
                'message_ru' => $message,
                'retryable' => $status >= 500,
                'action' => $status >= 500 ? 'Повторите запрос позже.' : 'Проверьте запрос.',
                'field_errors' => (object) ($exception instanceof ValidationException ? $exception->errors() : []),
                'correlation_id' => $id,
            ]], $status, $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [])
                ->header('X-Correlation-Id', $id);
        });
    })->create();
