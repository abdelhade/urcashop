<?php

namespace App\Payments\Gateways;

use App\Models\Order;
use App\Models\Payment;
use App\Models\StoreSetting;
use App\Payments\PaymentGateway;
use App\Payments\WebhookResult;
use Illuminate\Http\Request;

class CodGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'cod';
    }

    public function isConfigured(StoreSetting $settings): bool
    {
        return (bool) $settings->cod_enabled;
    }

    public function isOnline(): bool
    {
        return false;
    }

    public function initiate(Order $order, Payment $payment, StoreSetting $settings): ?string
    {
        return null;
    }

    public function parseWebhook(Request $request, StoreSetting $settings): WebhookResult
    {
        return WebhookResult::ignored();
    }

    public function cancel(Payment $payment, StoreSetting $settings): void {}
}
