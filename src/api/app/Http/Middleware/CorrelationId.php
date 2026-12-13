<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CorrelationId
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) Str::uuid();
        $request->attributes->set('correlation_id', $id);
        Log::withContext(['correlation_id' => $id]);
        if ($request->is('api/*') && ! $request->isMethodSafe() && is_file(config('studio.storage_root').'/.backup-maintenance')) {
            return response()->json(['error' => ['code' => 'BACKUP_MAINTENANCE', 'message_ru' => 'Выполняется резервное копирование. Повторите после завершения.', 'correlation_id' => $id]], 503)->header('Retry-After', '5')->header('X-Correlation-Id', $id);
        }
        $response = $next($request);
        $response->headers->set('X-Correlation-Id', $id);

        return $response;
    }
}
