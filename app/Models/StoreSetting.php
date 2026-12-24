<?php

namespace App\Models;

use App\Support\StorefrontConfig;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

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
        'banner_path',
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
        'storefront',
        'integrations',
    ];

    /** Serialized even when the row was just created, so the storefront always receives the full tree. */
    protected $appends = ['storefront', 'logo_url', 'banner_url'];

    protected $hidden = [
        'stripe_secret_key',
        'stripe_webhook_secret',
        'paymob_api_key',
        'paymob_integration_id',
        'paymob_iframe_id',
        'paymob_hmac_secret',
        'integrations',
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
            'integrations' => 'encrypted:array',
        ];
    }

    /** Always the complete settings tree: stored values laid over the defaults. */
    protected function storefront(): Attribute
    {
        return Attribute::make(
            // Serialization of an $appends accessor calls this with a null $value, so read the raw column instead.
            get: function (?string $value, array $attributes) {
                $raw = $attributes['storefront'] ?? $value;
                $decoded = is_string($raw) ? json_decode($raw, true) : null;

                $decoded = is_array($decoded) ? $decoded : [];

                // Before hero backgrounds existed an uploaded banner was always shown; keep that for those stores.
                if (! isset($decoded['home']['hero']['background']) && ! empty($attributes['banner_path'])) {
                    $decoded['home']['hero']['background'] = 'image';
                }

                $config = StorefrontConfig::merge($decoded ?: null);

                // Slides keep only the stored path; the browser needs a public URL.
                $config['home']['carousel']['slides'] = array_map(
                    fn ($slide) => is_array($slide) ? $slide + [
                        'image_url' => static::mediaUrl($slide['image'] ?? null),
                        'mobile_image' => null,
                        'mobile_image_url' => static::mediaUrl($slide['mobile_image'] ?? null),
                        'enabled' => true,
                        'starts_at' => null,
                        'ends_at' => null,
                    ] : $slide,
                    $config['home']['carousel']['slides'],
                );

                return $config;
            },
            set: fn (array $value) => json_encode($value, JSON_UNESCAPED_UNICODE),
        );
    }

    public function getLogoUrlAttribute(): ?string
    {
        return static::mediaUrl($this->attributes['logo_path'] ?? null);
    }

    public function getBannerUrlAttribute(): ?string
    {
        return static::mediaUrl($this->attributes['banner_path'] ?? null);
    }

    /** Public URL of an uploaded file; tenant uploads are served through tenancy's asset route. */
    public static function mediaUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return tenancy()->initialized ? tenant_asset($path) : Storage::disk('public')->url($path);
    }

    /** The tenant's logo doubles as the browser-tab icon; null on central pages or when no logo is set. */
    public static function faviconUrl(): ?string
    {
        if (! tenancy()->initialized) {
            return null;
        }

        try {
            return static::query()->first()?->logo_url;
        } catch (\Throwable) {
            return null;
        }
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
