<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Stancl\Tenancy\Database\Models\ImpersonationToken;
use Stancl\Tenancy\Features\UserImpersonation;

class AuthController extends Controller
{
    public function showLogin(): InertiaResponse
    {
        return Inertia::render('Tenant/Auth/Login');
    }

    public function login(Request $request, CartService $carts): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $throttleKey = 'tenant-login:'.tenant('id').':'.strtolower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'email' => "محاولات كثيرة، يرجى الانتظار {$seconds} ثانية.",
            ]);
        }

        $guestCart = $request->session()->get(CartService::SESSION_KEY);

        if (! Auth::attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ], (bool) ($credentials['remember'] ?? false))) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => 'بيانات الدخول غير صحيحة.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        $user = $request->user();

        if ($user) {
            $carts->mergeGuestCart($guestCart, $user);
            $request->session()->forget(CartService::SESSION_KEY);
        }

        return redirect()->intended($user && $user->isStaff() ? route('tenant.dashboard') : route('tenant.home'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('tenant.home');
    }

    public function impersonate(Request $request, string $token): RedirectResponse
    {
        $support = str_contains((string) ImpersonationToken::query()->whereKey($token)->value('redirect_url'), 'support=1');

        $response = UserImpersonation::makeResponse($token);

        // FR-PLT-08: platform support sessions are flagged so the dashboard shows a banner.
        $request->session()->put('platform_support', $support);

        return $response;
    }
}
