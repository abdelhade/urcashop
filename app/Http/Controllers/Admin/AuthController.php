<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function showLogin(Request $request): Response
    {
        if ($request->user()?->role === 'super_admin') {
            return redirect('/admin');
        }

        return Inertia::render('Admin/Login')->toResponse($request);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'admin-login:'.strtolower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'محاولات كثيرة، يرجى الانتظار '.RateLimiter::availableIn($key).' ثانية.',
            ]);
        }

        // Only platform admins may sign in here; other central users get the same generic error.
        if (! Auth::attempt([...$credentials, 'role' => 'super_admin'])) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['email' => 'بيانات الدخول غير صحيحة.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        AuditLog::record('admin.login', 'تسجيل دخول إلى لوحة المنصة');

        return redirect()->intended('/admin');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }
}
