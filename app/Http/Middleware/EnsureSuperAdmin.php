<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(tenancy()->initialized, 404);
        abort_unless($request->user()?->role === 'super_admin', 403, 'هذه الصفحة لمديري المنصة فقط.');

        return $next($request);
    }
}
