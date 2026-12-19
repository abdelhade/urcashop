<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** FR-STO-04: enable payment methods and store gateway keys (encrypted, never sent back to the browser). */
class PaymentSettingsController extends Controller
{
    public function edit(Request $request): InertiaResponse
    {
        $settings = StoreSetting::current();

        return Inertia::render('Tenant/Dashboard/Payments/Index', [
            'settings' => [
                'cod_enabled' => (bool) $settings->cod_enabled,
                'stripe_enabled' => (bool) $settings->stripe_enabled,
                'paymob_enabled' => (bool) $settings->paymob_enabled,
                'paymob_integration_id' => $settings->paymob_integration_id,
                'paymob_iframe_id' => $settings->paymob_iframe_id,
                // Only whether a secret exists — the value itself never leaves the server.
                'has' => collect(StoreSetting::SECRET_FIELDS)->mapWithKeys(fn ($f) => [$f => filled($settings->{$f})]),
            ],
            'gatewaysAllowed' => (bool) tenant()?->planAllows('payment_gateways'),
            'webhookUrls' => [
                'stripe' => url('/webhooks/stripe'),
                'paymob' => url('/webhooks/paymob'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cod_enabled' => ['boolean'],
            'stripe_enabled' => ['boolean'],
            'stripe_secret_key' => ['nullable', 'string', 'max:255', 'starts_with:sk_test_,sk_live_,rk_test_,rk_live_'],
            'stripe_webhook_secret' => ['nullable', 'string', 'max:255', 'starts_with:whsec_'],
            'paymob_enabled' => ['boolean'],
            'paymob_api_key' => ['nullable', 'string', 'max:2000'],
            'paymob_integration_id' => ['nullable', 'string', 'regex:/^\d+$/', 'max:50'],
            'paymob_iframe_id' => ['nullable', 'string', 'regex:/^\d+$/', 'max:50'],
            'paymob_hmac_secret' => ['nullable', 'string', 'max:255'],
        ], [
            'stripe_secret_key.starts_with' => 'المفتاح السري لـ Stripe يبدأ بـ sk_test_ أو sk_live_.',
            'stripe_webhook_secret.starts_with' => 'سر الـ Webhook لـ Stripe يبدأ بـ whsec_.',
            'paymob_integration_id.regex' => 'رقم التكامل أرقام فقط.',
            'paymob_iframe_id.regex' => 'رقم الـ iframe أرقام فقط.',
        ]);

        $settings = StoreSetting::current();
        $allowed = (bool) tenant()?->planAllows('payment_gateways');

        // Empty secret inputs mean "keep the stored value".
        foreach (StoreSetting::SECRET_FIELDS as $field) {
            if (blank($data[$field] ?? null)) {
                unset($data[$field]);
            }
        }

        $settings->fill($data);

        if (! $allowed && ($settings->stripe_enabled || $settings->paymob_enabled)) {
            throw ValidationException::withMessages(['stripe_enabled' => 'بوابات الدفع الإلكتروني متاحة من الباقة الأساسية (Basic) فأعلى.']);
        }

        if ($settings->stripe_enabled && ! $settings->stripeConfigured()) {
            throw ValidationException::withMessages(['stripe_secret_key' => 'أدخل المفتاح السري وسر الـ Webhook قبل تفعيل Stripe.']);
        }

        if ($settings->paymob_enabled && ! $settings->paymobConfigured()) {
            throw ValidationException::withMessages(['paymob_api_key' => 'أكمل كل بيانات Paymob قبل التفعيل.']);
        }

        if (! $settings->cod_enabled && ! $settings->stripe_enabled && ! $settings->paymob_enabled) {
            throw ValidationException::withMessages(['cod_enabled' => 'يجب تفعيل طريقة دفع واحدة على الأقل.']);
        }

        $settings->save();

        return back()->with('success', 'تم حفظ إعدادات الدفع.');
    }
}
