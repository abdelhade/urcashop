<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** Platform admin actions (FR-PLT-08). Rows are append-only. */
class AuditLog extends Model
{
    use CentralConnection;

    public const UPDATED_AT = null;

    public const ACTION_LABELS = [
        'tenant.suspended' => 'إيقاف متجر',
        'tenant.activated' => 'تفعيل متجر',
        'tenant.plan_changed' => 'تغيير الباقة',
        'tenant.impersonated' => 'دخول كمالك المتجر (دعم)',
        'tenant.cancelled' => 'إلغاء اشتراك',
        'tenant.restored' => 'استعادة متجر',
        'tenant.purged' => 'حذف نهائي',
        'plan.created' => 'إنشاء باقة',
        'plan.updated' => 'تعديل باقة',
        'plan.deleted' => 'حذف باقة',
        'invoice.issued' => 'إصدار فاتورة',
        'invoice.paid' => 'تسجيل سداد فاتورة',
        'invoice.voided' => 'إلغاء فاتورة',
        'invoice.overdue' => 'فاتورة متأخرة',
        'wallet.topup' => 'شحن رصيد دفع مسبق',
        'wallet.adjustment' => 'تسوية رصيد',
        'billing.setup_paid' => 'تسجيل رسوم الاشتراك الأولى',
        'billing.annual_paid' => 'تسجيل اشتراك سنوي',
        'admin.login' => 'دخول مدير',
    ];

    protected $fillable = ['user_id', 'action', 'tenant_id', 'description', 'meta', 'ip'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param array<string, mixed> $meta */
    public static function record(string $action, string $description, ?string $tenantId = null, array $meta = []): self
    {
        // Scheduled commands have no user; their rows show as "system".
        $user = request()->user();

        return static::create([
            'user_id' => $user?->getKey(),
            'action' => $action,
            'tenant_id' => $tenantId,
            'description' => $description,
            'meta' => $meta ?: null,
            'ip' => $user ? request()->ip() : null,
        ]);
    }
}
