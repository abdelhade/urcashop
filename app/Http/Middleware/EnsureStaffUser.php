<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('tenant.login');
        }

        if (! $user->isStaff()) {
            abort(403, 'غير مصرح لك بالوصول إلى لوحة تحكم المتجر.');
        }

        return $next($request);
    }
}
