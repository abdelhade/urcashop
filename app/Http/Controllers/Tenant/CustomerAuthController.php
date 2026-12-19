<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** FR-CUS-01: customer accounts live in the store's own database (isolated per store). */
class CustomerAuthController extends Controller
{
    public function showRegister(): InertiaResponse
    {
        return Inertia::render('Tenant/Auth/Register');
    }

    public function register(Request $request, CartService $carts): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9\s\-]{7,20}$/'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'email.unique' => 'هذا البريد مسجل بالفعل في هذا المتجر.',
            'phone.regex' => 'رقم الهاتف غير صحيح.',
        ]);

        $user = User::create([...$data, 'role' => 'customer']);

        $guestCart = $request->session()->get(CartService::SESSION_KEY);
        Auth::login($user);
        $request->session()->regenerate();
        $carts->mergeGuestCart($guestCart, $user);
        $request->session()->forget(CartService::SESSION_KEY);

        return redirect()->intended(route('tenant.home'))->with('success', 'تم إنشاء حسابك بنجاح.');
    }
}
