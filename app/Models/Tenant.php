<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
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
            'suspended_reason',
            'cancelled_at',
            'purge_at',
        ];
    }

    protected function casts(): array
    {
        return [
            'current_period_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'purge_at' => 'datetime',
        ];
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(MerchantInvoice::class);
    }

    public function planConfig(): array
    {
        return Plan::resolve($this->plan);
    }

    public function maxProducts(): ?int
    {
        return $this->planConfig()['max_products'] ?? null;
    }

    public function maxStaff(): ?int
    {
        return $this->planConfig()['max_staff'] ?? null;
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
