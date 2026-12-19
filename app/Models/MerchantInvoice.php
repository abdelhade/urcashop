<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** FR-PLT-09/11: monthly merchant invoice = plan fee + sales commission. */
class MerchantInvoice extends Model
{
    use CentralConnection;

    public const STATUS_ISSUED = 'issued';
    public const STATUS_REVIEW = 'review';
    public const STATUS_PAID = 'paid';
    public const STATUS_OVERDUE = 'overdue';
    public const STATUS_VOID = 'void';

    public const STATUS_LABELS = [
        self::STATUS_ISSUED => 'مُصدرة',
        self::STATUS_REVIEW => 'تحتاج مراجعة',
        self::STATUS_OVERDUE => 'متأخرة',
        self::STATUS_PAID => 'مدفوعة',
        self::STATUS_VOID => 'ملغاة',
    ];

    protected $fillable = [
        'number', 'tenant_id', 'tenant_name', 'period_start', 'period_end', 'plan_key', 'plan_name', 'billing_cycle',
        'subscription_amount', 'store_currency', 'gmv', 'orders_count', 'commission_rate', 'commission_amount',
        'total', 'status', 'note', 'issued_at', 'due_at', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'subscription_amount' => 'decimal:2',
            'gmv' => 'decimal:2',
            'commission_rate' => 'float',
            'commission_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'orders_count' => 'integer',
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_ISSUED, self::STATUS_REVIEW, self::STATUS_OVERDUE], true);
    }
}
