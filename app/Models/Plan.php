<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** FR-PLT-07: subscription plans and their limits, editable by the platform admin. */
class Plan extends Model
{
    use CentralConnection;

    /** Billing modes: free (capped completed orders), prepaid (wallet), invoice (accrued credit), annual (flat yearly). */
    public const MODES = ['free', 'prepaid', 'invoice', 'annual'];

    protected $fillable = [
        'key',
        'name',
        'billing_mode',
        'price_monthly',
        'price_yearly',
        'commission_rate',
        'order_fee',
        'discount_rate',
        'setup_fee',
        'invoice_threshold',
        'max_completed_orders',
        'max_products',
        'max_staff',
        'features',
        'is_active',
        'is_public',
        'sort_order',
    ];

    private const CACHE = 'plans.resolved';

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'commission_rate' => 'float',
            'order_fee' => 'decimal:2',
            'discount_rate' => 'float',
            'setup_fee' => 'decimal:2',
            'invoice_threshold' => 'decimal:2',
            'max_completed_orders' => 'integer',
            'max_products' => 'integer',
            'max_staff' => 'integer',
            'features' => 'array',
            'is_active' => 'boolean',
            'is_public' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::flushResolved());
        static::deleted(fn () => self::flushResolved());
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Plan limits in the same shape as config/plans.php, falling back to the config for unknown keys.
     *
     * @return array<string, mixed>
     */
    public static function resolve(?string $key): array
    {
        $key = $key ?: 'free';
        $cache = app()->bound(self::CACHE) ? app(self::CACHE) : [];

        if (! array_key_exists($key, $cache)) {
            $plan = static::query()->where('key', $key)->first();

            $limits = $plan
                ? $plan->toLimits()
                : config("plans.plans.{$key}", config('plans.plans.free'));

            $limits['key'] ??= $key;
            $limits['billing_mode'] ??= in_array($key, self::MODES, true) ? $key : 'free';
            $limits['effective_order_fee'] ??= round((float) ($limits['order_fee'] ?? 0) * (1 - (float) ($limits['discount_rate'] ?? 0)), 2);
            $limits['setup_fee'] ??= 0;
            $limits['invoice_threshold'] ??= null;
            $limits['max_completed_orders'] ??= null;
            $limits['discount_rate'] ??= 0;
            $limits['order_fee'] ??= 0;

            $cache[$key] = $limits;

            app()->instance(self::CACHE, $cache);
        }

        return $cache[$key];
    }

    public static function flushResolved(): void
    {
        app()->forgetInstance(self::CACHE);
    }

    /** @return array<string, mixed> */
    public function toLimits(): array
    {
        $mode = $this->billing_mode && in_array($this->billing_mode, self::MODES, true)
            ? $this->billing_mode
            : (in_array($this->key, self::MODES, true) ? $this->key : 'free');

        $orderFee = (float) ($this->order_fee ?? 0);
        $discount = (float) ($this->discount_rate ?? 0);

        return [
            'key' => $this->key,
            'name' => $this->name,
            'billing_mode' => $mode,
            'price_monthly' => $this->price_monthly === null ? null : (float) $this->price_monthly,
            'price_yearly' => $this->price_yearly === null ? null : (float) $this->price_yearly,
            'commission_rate' => (float) $this->commission_rate,
            'order_fee' => $orderFee,
            'discount_rate' => $discount,
            'effective_order_fee' => round($orderFee * (1 - $discount), 2),
            'setup_fee' => (float) ($this->setup_fee ?? 0),
            'invoice_threshold' => $this->invoice_threshold === null ? null : (float) $this->invoice_threshold,
            'max_completed_orders' => $this->max_completed_orders,
            'max_products' => $this->max_products,
            'max_staff' => $this->max_staff,
            'features' => $this->features ?? [],
        ];
    }

    public function billingMode(): string
    {
        return $this->toLimits()['billing_mode'];
    }

    /** Fee charged per completed order after any plan discount (invoice plan: 2 * 0.8 = 1.60). */
    public function effectiveOrderFee(): float
    {
        return (float) $this->toLimits()['effective_order_fee'];
    }

    public function priceFor(string $cycle): ?float
    {
        $price = $cycle === 'yearly' ? $this->price_yearly : $this->price_monthly;

        return $price === null ? null : (float) $price;
    }
}
