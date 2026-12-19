<?php

namespace App\Payments\Gateways;

use App\Models\Order;
use App\Models\Payment;
use App\Models\StoreSetting;
use App\Payments\InvalidWebhookSignature;
use App\Payments\PaymentGateway;
use App\Payments\PaymentInitiationException;
use App\Payments\WebhookResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Stripe Checkout Sessions over the REST API (no SDK dependency). */
class StripeGateway implements PaymentGateway
{
    private const SIGNATURE_TOLERANCE_SECONDS = 300;

    public function key(): string
    {
        return 'stripe';
    }

    public function isConfigured(StoreSetting $settings): bool
    {
        return (bool) $settings->stripe_enabled && $settings->stripeConfigured();
    }

    public function isOnline(): bool
    {
        return true;
    }

    public function initiate(Order $order, Payment $payment, StoreSetting $settings): ?string
    {
        $returnUrl = route('tenant.orders.show', ['token' => $order->token]);

        $params = [
            'mode' => 'payment',
            'success_url' => $returnUrl.'?payment=return',
            'cancel_url' => $returnUrl.'?payment=cancelled',
            'client_reference_id' => $order->token,
            // Stripe's minimum session lifetime is 30 minutes; the shorter stock hold is enforced on our side.
            'expires_at' => now()->addMinutes(30)->timestamp,
            'metadata' => [
                'order_number' => $order->number,
                'tenant' => (string) tenant('id'),
            ],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($order->currency),
                    'unit_amount' => $order->totalInMinorUnits(),
                    'product_data' => ['name' => "طلب {$order->number}"],
                ],
            ]],
        ];

        if ($order->customer_email) {
            $params['customer_email'] = $order->customer_email;
        }

        try {
            $response = Http::withToken((string) $settings->stripe_secret_key)
                ->asForm()
                ->timeout(20)
                ->post($this->baseUrl().'/v1/checkout/sessions', $params);
        } catch (ConnectionException $e) {
            throw new PaymentInitiationException('تعذر الاتصال ببوابة Stripe، حاول مرة أخرى.', previous: $e);
        }

        if ($response->failed() || ! $response->json('url')) {
            Log::warning('Stripe session creation failed', ['order' => $order->number, 'body' => $response->json()]);

            throw new PaymentInitiationException('تعذر بدء الدفع عبر Stripe، حاول مرة أخرى أو اختر طريقة دفع أخرى.');
        }

        $payment->update([
            'reference' => $response->json('id'),
            'redirect_url' => $response->json('url'),
        ]);

        return $response->json('url');
    }

    public function parseWebhook(Request $request, StoreSetting $settings): WebhookResult
    {
        $payload = $request->getContent();
        $this->verifySignature($payload, (string) $request->header('Stripe-Signature'), (string) $settings->stripe_webhook_secret);

        $event = json_decode($payload, true) ?: [];
        $session = $event['data']['object'] ?? [];
        $reference = $session['id'] ?? null;
        $amount = isset($session['amount_total']) ? (int) $session['amount_total'] : null;

        return match ($event['type'] ?? null) {
            'checkout.session.completed' => ($session['payment_status'] ?? null) === 'paid'
                ? new WebhookResult(WebhookResult::PAID, $reference, $amount, $event)
                : WebhookResult::ignored($event),
            'checkout.session.async_payment_succeeded' => new WebhookResult(WebhookResult::PAID, $reference, $amount, $event),
            'checkout.session.expired',
            'checkout.session.async_payment_failed' => new WebhookResult(WebhookResult::FAILED, $reference, $amount, $event),
            default => WebhookResult::ignored($event),
        };
    }

    public function cancel(Payment $payment, StoreSetting $settings): void
    {
        if (! $payment->reference || ! $settings->stripeConfigured()) {
            return;
        }

        try {
            Http::withToken((string) $settings->stripe_secret_key)
                ->timeout(10)
                ->post($this->baseUrl()."/v1/checkout/sessions/{$payment->reference}/expire");
        } catch (\Throwable $e) {
            Log::info('Stripe session expire failed', ['payment' => $payment->id, 'error' => $e->getMessage()]);
        }
    }

    /** https://docs.stripe.com/webhooks#verify-manually */
    public function verifySignature(string $payload, string $header, string $secret): void
    {
        if ($secret === '' || $header === '') {
            throw new InvalidWebhookSignature('Missing Stripe signature or secret.');
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') {
                $timestamp = (int) $v;
            } elseif ($k === 'v1') {
                $signatures[] = $v;
            }
        }

        if (! $timestamp || ! $signatures || abs(time() - $timestamp) > self::SIGNATURE_TOLERANCE_SECONDS) {
            throw new InvalidWebhookSignature('Stripe signature expired or malformed.');
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }

        throw new InvalidWebhookSignature('Stripe signature mismatch.');
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.stripe.base_url', 'https://api.stripe.com'), '/');
    }
}
