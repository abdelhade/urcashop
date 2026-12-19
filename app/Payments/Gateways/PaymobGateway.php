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
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Paymob Accept: auth token → order → payment key → hosted iframe. */
class PaymobGateway implements PaymentGateway
{
    /** Field order mandated by Paymob for the "transaction processed" callback HMAC. */
    private const HMAC_FIELDS = [
        'amount_cents',
        'created_at',
        'currency',
        'error_occured',
        'has_parent_transaction',
        'id',
        'integration_id',
        'is_3d_secure',
        'is_auth',
        'is_capture',
        'is_refunded',
        'is_standalone_payment',
        'is_voided',
        'order.id',
        'owner',
        'pending',
        'source_data.pan',
        'source_data.sub_type',
        'source_data.type',
        'success',
    ];

    public function key(): string
    {
        return 'paymob';
    }

    public function isConfigured(StoreSetting $settings): bool
    {
        return (bool) $settings->paymob_enabled && $settings->paymobConfigured();
    }

    public function isOnline(): bool
    {
        return true;
    }

    public function initiate(Order $order, Payment $payment, StoreSetting $settings): ?string
    {
        try {
            $auth = $this->post('/api/auth/tokens', ['api_key' => (string) $settings->paymob_api_key]);
            $token = $auth->json('token');

            $paymobOrder = $this->post('/api/ecommerce/orders', [
                'auth_token' => $token,
                'delivery_needed' => false,
                'amount_cents' => $order->totalInMinorUnits(),
                'currency' => $order->currency,
                // Must be unique across the merchant's Paymob account.
                'merchant_order_id' => tenant('id').'-'.$order->number.'-'.$payment->id,
                'items' => [],
            ]);
            $paymobOrderId = (string) $paymobOrder->json('id');

            [$firstName, $lastName] = array_pad(explode(' ', trim($order->customer_name), 2), 2, 'NA');

            $paymentKey = $this->post('/api/acceptance/payment_keys', [
                'auth_token' => $token,
                'amount_cents' => $order->totalInMinorUnits(),
                'expiration' => (int) config('plans.reservation_minutes', 15) * 60,
                'order_id' => $paymobOrderId,
                'currency' => $order->currency,
                'integration_id' => (int) $settings->paymob_integration_id,
                'lock_order_when_paid' => true,
                'billing_data' => [
                    'first_name' => $firstName ?: 'NA',
                    'last_name' => $lastName ?: 'NA',
                    'email' => $order->customer_email ?: 'na@example.com',
                    'phone_number' => $order->customer_phone,
                    'street' => mb_substr($order->address_line, 0, 120),
                    'city' => $order->city ?: 'NA',
                    'state' => $order->shipping_zone_name ?: 'NA',
                    'country' => 'EG',
                    'apartment' => 'NA',
                    'floor' => 'NA',
                    'building' => 'NA',
                    'postal_code' => 'NA',
                    'shipping_method' => 'NA',
                ],
            ]);
        } catch (ConnectionException $e) {
            throw new PaymentInitiationException('تعذر الاتصال ببوابة Paymob، حاول مرة أخرى.', previous: $e);
        }

        $url = rtrim($this->baseUrl(), '/')."/api/acceptance/iframes/{$settings->paymob_iframe_id}?payment_token=".$paymentKey->json('token');

        $payment->update(['reference' => $paymobOrderId, 'redirect_url' => $url]);

        return $url;
    }

    public function parseWebhook(Request $request, StoreSetting $settings): WebhookResult
    {
        $body = $request->json()->all();

        if (($body['type'] ?? null) !== 'TRANSACTION') {
            return WebhookResult::ignored($body);
        }

        $obj = $body['obj'] ?? [];
        $this->verifyHmac($obj, (string) $request->query('hmac'), (string) $settings->paymob_hmac_secret);

        $reference = (string) (Arr::get($obj, 'order.id') ?? Arr::get($obj, 'order'));
        $amount = isset($obj['amount_cents']) ? (int) $obj['amount_cents'] : null;

        if (($obj['pending'] ?? false) === true) {
            return new WebhookResult(WebhookResult::IGNORED, $reference, $amount, $body);
        }

        return new WebhookResult(
            ($obj['success'] ?? false) === true ? WebhookResult::PAID : WebhookResult::FAILED,
            $reference,
            $amount,
            $body,
        );
    }

    public function cancel(Payment $payment, StoreSetting $settings): void
    {
        // Payment keys expire on Paymob's side after the same window as our stock hold.
    }

    /** @param  array<string, mixed>  $obj */
    public function computeHmac(array $obj, string $secret): string
    {
        $concatenated = '';

        foreach (self::HMAC_FIELDS as $field) {
            $value = Arr::get($obj, $field);
            $concatenated .= match (true) {
                is_bool($value) => $value ? 'true' : 'false',
                $value === null => '',
                default => (string) $value,
            };
        }

        return hash_hmac('sha512', $concatenated, $secret);
    }

    /** @param  array<string, mixed>  $obj */
    private function verifyHmac(array $obj, string $given, string $secret): void
    {
        if ($secret === '' || $given === '' || ! hash_equals($this->computeHmac($obj, $secret), strtolower($given))) {
            throw new InvalidWebhookSignature('Paymob HMAC mismatch.');
        }
    }

    /** @param  array<string, mixed>  $data */
    private function post(string $path, array $data): Response
    {
        $response = Http::acceptJson()->timeout(20)->post(rtrim($this->baseUrl(), '/').$path, $data);

        if ($response->failed()) {
            Log::warning('Paymob request failed', ['path' => $path, 'status' => $response->status(), 'body' => $response->json()]);

            throw new PaymentInitiationException('تعذر بدء الدفع عبر Paymob، حاول مرة أخرى أو اختر طريقة دفع أخرى.');
        }

        return $response;
    }

    private function baseUrl(): string
    {
        return (string) config('services.paymob.base_url', 'https://accept.paymob.com');
    }
}
