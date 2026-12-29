<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** Prepaid wallet ledger: top-ups recorded by the platform admin and per-order fee deductions. */
class WalletTransaction extends Model
{
    use CentralConnection;

    public const TYPE_TOPUP = 'topup';

    public const TYPE_ORDER_FEE = 'order_fee';

    public const TYPE_ORDER_FEE_REFUND = 'order_fee_refund';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPE_LABELS = [
        self::TYPE_TOPUP => 'شحن رصيد',
        self::TYPE_ORDER_FEE => 'رسوم طلب تام',
        self::TYPE_ORDER_FEE_REFUND => 'استرداد رسوم طلب',
        self::TYPE_ADJUSTMENT => 'تسوية يدوية',
    ];

    protected $fillable = [
        'tenant_id', 'type', 'amount', 'balance_after', 'reference', 'note', 'user_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }
}
