<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** FR-PLT-07: subscription plans and their limits, editable by the platform admin. */
class Plan extends Model
{
    use CentralConnection;

    protected $fillable = [
        'key',
        'name',
        'price_monthly',
        'price_yearly',
        'commission_rate',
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

            $cache[$key] = $plan
                ? $plan->toLimits()
                : config("plans.plans.{$key}", config('plans.plans.free'));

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
        return [
            'key' => $this->key,
            'name' => $this->name,
            'price_monthly' => $this->price_monthly === null ? null : (float) $this->price_monthly,
            'price_yearly' => $this->price_yearly === null ? null : (float) $this->price_yearly,
            'commission_rate' => (float) $this->commission_rate,
            'max_products' => $this->max_products,
            'max_staff' => $this->max_staff,
            'features' => $this->features ?? [],
        ];
    }

    public function priceFor(string $cycle): ?float
    {
        $price = $cycle === 'yearly' ? $this->price_yearly : $this->price_monthly;

        return $price === null ? null : (float) $price;
    }
}
