<?php

namespace App\Payments;

use App\Models\StoreSetting;
use App\Payments\Gateways\CodGateway;
use App\Payments\Gateways\PaymobGateway;
use App\Payments\Gateways\StripeGateway;
use InvalidArgumentException;

class PaymentManager
{
    /** @var array<string, class-string<PaymentGateway>> */
    private const GATEWAYS = [
        'cod' => CodGateway::class,
        'stripe' => StripeGateway::class,
        'paymob' => PaymobGateway::class,
    ];

    public function gateway(string $key): PaymentGateway
    {
        $class = self::GATEWAYS[$key] ?? throw new InvalidArgumentException("Unknown payment gateway [{$key}].");

        return app($class);
    }

    public function exists(string $key): bool
    {
        return isset(self::GATEWAYS[$key]);
    }

    /** Methods the customer may choose right now: configured by the merchant and allowed by the plan. */
    public function available(StoreSetting $settings): array
    {
        $onlineAllowed = $this->onlineGatewaysAllowed();

        return array_values(array_filter(array_keys(self::GATEWAYS), function (string $key) use ($settings, $onlineAllowed) {
            $gateway = $this->gateway($key);

            return $gateway->isConfigured($settings) && (! $gateway->isOnline() || $onlineAllowed);
        }));
    }

    protected function onlineGatewaysAllowed(): bool
    {
        return (bool) tenant()?->planAllows('payment_gateways');
    }
}
