<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PasswordResetController extends Controller
{
    public function showForgot(Request $request): InertiaResponse
    {
        return Inertia::render('Tenant/Auth/ForgotPassword', [
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        try {
            $status = Password::sendResetLink($request->only('email'));
        } catch (\Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                'email' => 'تعذر إرسال رسالة إعادة التعيين الآن. حاول مرة أخرى لاحقًا.',
            ]);
        }

        if ($status === Password::RESET_THROTTLED) {
            throw ValidationException::withMessages([
                'email' => 'انتظر دقيقة قبل طلب رابط جديد.',
            ]);
        }

        return back()->with('success', 'إذا كان هذا البريد مسجلًا لدينا، ستصلك رسالة لإعادة تعيين كلمة المرور.');
    }

    public function showReset(Request $request, string $token): InertiaResponse
    {
        return Inertia::render('Tenant/Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'رابط إعادة التعيين غير صالح أو منتهٍ. اطلب رابطًا جديدًا.',
            ]);
        }

        return redirect()->route('tenant.login')->with('success', 'تم تعيين كلمة المرور بنجاح. سجّل الدخول الآن.');
    }
}
