<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if (tenancy()->initialized && tenant('status') !== 'active') {
            return Inertia::render('Tenant/Suspended', [
                'storeName' => tenant('name'),
                'status' => tenant('status'),
                'reason' => tenant('suspended_reason'),
            ])->toResponse($request)->setStatusCode(503);
        }

        return $next($request);
    }
}
