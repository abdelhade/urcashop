<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\StoreSetting;
use Illuminate\Http\Request;

/** FR-PAY-07: every gateway sits behind this contract so new ones can be added without touching checkout. */
interface PaymentGateway
{
    public function key(): string;

    /** Configured by the merchant (keys present + enabled). Plan limits are checked by PaymentManager. */
    public function isConfigured(StoreSetting $settings): bool;

    /** Whether the gateway takes the money online (needs a stock hold + webhook) or offline (COD). */
    public function isOnline(): bool;

    /**
     * Start a payment. Returns the URL to send the customer to, or null for offline methods.
     * Must store the gateway reference on $payment.
     *
     * @throws PaymentInitiationException
     */
    public function initiate(Order $order, Payment $payment, StoreSetting $settings): ?string;

    /**
     * Verify and interpret an incoming webhook. Confirmation of a payment must come from
     * here only, never from the customer's redirect (FR-PAY-04).
     *
     * @throws InvalidWebhookSignature
     */
    public function parseWebhook(Request $request, StoreSetting $settings): WebhookResult;

    /** Best-effort: stop a pending payment from being completed (hold expired). */
    public function cancel(Payment $payment, StoreSetting $settings): void;
}
