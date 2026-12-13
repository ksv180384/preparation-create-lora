<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireWorkerToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('studio.worker_token');
        abort_unless(is_string($secret) && $secret !== '' && hash_equals($secret, $request->bearerToken() ?? ''), 401);

        return $next($request);
    }
}
