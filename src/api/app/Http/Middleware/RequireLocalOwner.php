<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireLocalOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->session()->get('owner_id') === config('studio.owner_id'), 401);

        return $next($request);
    }
}
