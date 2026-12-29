<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::STATUS_ACTIVE => 'نشط',
        self::STATUS_SUSPENDED => 'موقوف',
        self::STATUS_CANCELLED => 'ملغي (فترة الاحتفاظ)',
    ];

    public const SUSPEND_REASONS = [
        'unpaid_invoice' => 'فاتورة غير مدفوعة',
        'policy' => 'مخالفة سياسات المنصة',
        'owner_request' => 'بطلب من التاجر',
        'other' => 'سبب آخر',
    ];

    /** Legacy cycles kept for stored rows: annual plan = yearly, everything else monthly. */
    public const BILLING_CYCLES = ['monthly' => 'شهري', 'yearly' => 'سنوي'];

    public static function getCustomColumns(): array
    {
        return [
            'id',
            'name',
            'plan',
            'status',
            'billing_cycle',
            'current_period_ends_at',
            'wallet_balance',
            'completed_orders_count',
            'unbilled_amount',
            'unbilled_orders_count',
            'unbilled_since',
            'setup_fee_paid_at',
            'suspended_reason',
            'cancelled_at',
            'purge_at',
        ];
    }

    protected function casts(): array
    {
        return [
            'current_period_ends_at' => 'datetime',
            'wallet_balance' => 'decimal:2',
            'unbilled_amount' => 'decimal:2',
            'completed_orders_count' => 'integer',
            'unbilled_orders_count' => 'integer',
            'unbilled_since' => 'datetime',
            'setup_fee_paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'purge_at' => 'datetime',
        ];
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(MerchantInvoice::class);
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class)->latest('id');
    }

    public function planConfig(): array
    {
        return Plan::resolve($this->plan);
    }

    public function billingMode(): string
    {
        return (string) ($this->planConfig()['billing_mode'] ?? 'free');
    }

    public function effectiveOrderFee(): float
    {
        return (float) ($this->planConfig()['effective_order_fee'] ?? 0);
    }

    public function maxProducts(): ?int
    {
        return $this->planConfig()['max_products'] ?? null;
    }

    public function maxStaff(): ?int
    {
        return $this->planConfig()['max_staff'] ?? null;
    }

    public function maxCompletedOrders(): ?int
    {
        $max = $this->planConfig()['max_completed_orders'] ?? null;

        return $max === null ? null : (int) $max;
    }

    /** Free plan only: the lifetime completed-order cap has been reached, so checkout closes. */
    public function freeLimitReached(): bool
    {
        $max = $this->maxCompletedOrders();

        return $this->billingMode() === 'free'
            && $max !== null
            && (int) ($this->completed_orders_count ?? 0) >= $max;
    }

    public function hasOpenInvoice(): bool
    {
        if (! Schema::hasTable('merchant_invoices')) {
            return false;
        }

        return $this->invoices()
            ->whereIn('status', [MerchantInvoice::STATUS_ISSUED, MerchantInvoice::STATUS_REVIEW, MerchantInvoice::STATUS_OVERDUE])
            ->exists();
    }

    /** True once an unpaid invoice has passed its 2-day grace period. */
    public function hasOverdueInvoice(): bool
    {
        if (! Schema::hasTable('merchant_invoices')) {
            return false;
        }

        return $this->invoices()
            ->where(function ($q) {
                $q->where('status', MerchantInvoice::STATUS_OVERDUE)
                    ->orWhere(function ($q2) {
                        $q2->where('status', MerchantInvoice::STATUS_ISSUED)
                            ->whereNotNull('due_at')
                            ->where('due_at', '<=', now());
                    });
            })
            ->exists();
    }

    /**
     * The store keeps running and receiving orders, but the merchant cannot see
     * customer details until the prepaid wallet is topped up, the setup fee /
     * outstanding invoice is settled, or the annual term is renewed.
     */
    public function customerDataLocked(): bool
    {
        return $this->lockReason() !== null;
    }

    public function lockReason(): ?string
    {
        if ($this->isDemo()) {
            return null;
        }

        return match ($this->billingMode()) {
            'prepaid' => (float) ($this->wallet_balance ?? 0) < $this->effectiveOrderFee()
                ? 'رصيد الدفع المسبق أقل من رسوم الطلب؛ اشحن الرصيد لإظهار بيانات العملاء.'
                : null,
            'invoice' => $this->hasOverdueInvoice()
                ? 'توجد فاتورة مستحقة تجاوزت مهلة اليومين؛ أضف رصيدًا (سند قبض) لإظهار بيانات الطلبات.'
                : null,
            'annual' => ! $this->current_period_ends_at || $this->current_period_ends_at->isPast()
                ? 'انتهى الاشتراك السنوي؛ جدّده لإظهار بيانات العملاء.'
                : null,
            default => null,
        };
    }

    /** @return array<string, mixed> */
    public function billingSummary(): array
    {
        $config = $this->planConfig();
        $max = $this->maxCompletedOrders();
        $reason = $this->lockReason();

        return [
            'plan_key' => $this->plan ?: 'free',
            'plan_name' => $config['name'] ?? $this->plan,
            'billing_mode' => $this->billingMode(),
            'order_fee' => (float) ($config['order_fee'] ?? 0),
            'discount_rate' => (float) ($config['discount_rate'] ?? 0),
            'effective_order_fee' => $this->effectiveOrderFee(),
            'setup_fee' => (float) ($config['setup_fee'] ?? 0),
            'setup_fee_paid_at' => $this->setup_fee_paid_at?->toIso8601String(),
            'invoice_threshold' => $config['invoice_threshold'] ?? null,
            'wallet_balance' => (float) ($this->wallet_balance ?? 0),
            'completed_orders_count' => (int) ($this->completed_orders_count ?? 0),
            'max_completed_orders' => $max,
            'free_limit_reached' => $this->freeLimitReached(),
            'unbilled_amount' => (float) ($this->unbilled_amount ?? 0),
            'unbilled_orders_count' => (int) ($this->unbilled_orders_count ?? 0),
            'unbilled_since' => $this->unbilled_since?->toIso8601String(),
            'current_period_ends_at' => $this->current_period_ends_at?->toIso8601String(),
            'price_yearly' => $config['price_yearly'] ?? null,
            'customer_data_locked' => $reason !== null,
            'lock_reason' => $reason,
        ];
    }

    public function planAllows(string $feature): bool
    {
        return (bool) ($this->planConfig()['features'][$feature] ?? false);
    }

    public function isDemo(): bool
    {
        return $this->id === 'demo' || (bool) $this->getAttribute('is_demo');
    }

    public function primaryDomain(): ?string
    {
        return $this->domains->first()?->domain;
    }
}
