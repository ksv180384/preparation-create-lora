<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

class VerifyLocalRequest extends PreventRequestForgery
{
    public function handle($request, Closure $next)
    {
        if ($request->is('api/*')) {
            $origin = $request->headers->get('Origin');
            abort_unless(in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true), 403);
            abort_if($origin !== null && $origin !== $request->getSchemeAndHttpHost(), 403);
            abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        }

        return parent::handle($request, $next);
    }

    protected function hasValidOrigin($request)
    {
        // Для API запись требует сессионного токена и при запросе из того же источника.
        return ! $request->is('api/*') && parent::hasValidOrigin($request);
    }
}
