<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreSetting extends Model
{
    /** Gateway secrets: stored encrypted (NFR-SEC-04) and never serialized to the browser. */
    public const SECRET_FIELDS = [
        'stripe_secret_key',
        'stripe_webhook_secret',
        'paymob_api_key',
        'paymob_hmac_secret',
    ];

    protected $fillable = [
        'store_name',
        'tagline',
        'logo_path',
        'primary_color',
        'contact_email',
        'contact_phone',
        'currency',
        'locale',
        'timezone',
        'onboarding_completed',
        'cod_enabled',
        'stripe_enabled',
        'stripe_secret_key',
        'stripe_webhook_secret',
        'paymob_enabled',
        'paymob_api_key',
        'paymob_integration_id',
        'paymob_iframe_id',
        'paymob_hmac_secret',
    ];

    protected $hidden = [
        'stripe_secret_key',
        'stripe_webhook_secret',
        'paymob_api_key',
        'paymob_integration_id',
        'paymob_iframe_id',
        'paymob_hmac_secret',
    ];

    protected function casts(): array
    {
        return [
            'onboarding_completed' => 'boolean',
            'cod_enabled' => 'boolean',
            'stripe_enabled' => 'boolean',
            'paymob_enabled' => 'boolean',
            'stripe_secret_key' => 'encrypted',
            'stripe_webhook_secret' => 'encrypted',
            'paymob_api_key' => 'encrypted',
            'paymob_hmac_secret' => 'encrypted',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate(
            [],
            [
                'store_name' => tenant('name') ?? 'متجري',
                'currency' => 'EGP',
                'locale' => 'ar',
                'timezone' => 'Africa/Cairo',
                'primary_color' => '#00aeef',
                'onboarding_completed' => false,
            ]
        );
    }

    public function stripeConfigured(): bool
    {
        return filled($this->stripe_secret_key) && filled($this->stripe_webhook_secret);
    }

    public function paymobConfigured(): bool
    {
        return filled($this->paymob_api_key)
            && filled($this->paymob_integration_id)
            && filled($this->paymob_iframe_id)
            && filled($this->paymob_hmac_secret);
    }
}
