<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SHIPPED = 'shipped';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_LABELS = [
        self::STATUS_PENDING_PAYMENT => 'بانتظار الدفع',
        self::STATUS_PENDING => 'بانتظار التأكيد',
        self::STATUS_CONFIRMED => 'مؤكد',
        self::STATUS_PROCESSING => 'قيد التجهيز',
        self::STATUS_SHIPPED => 'تم الشحن',
        self::STATUS_DELIVERED => 'تم التسليم',
        self::STATUS_CANCELLED => 'ملغي',
        self::STATUS_REFUNDED => 'مسترد',
    ];

    public const PAYMENT_METHOD_LABELS = [
        'cod' => 'الدفع عند الاستلام',
        'stripe' => 'بطاقة (Stripe)',
        'paymob' => 'بطاقة / محفظة (Paymob)',
    ];

    protected $fillable = [
        'number',
        'token',
        'idempotency_key',
        'user_id',
        'status',
        'payment_method',
        'payment_status',
        'customer_name',
        'customer_phone',
        'customer_email',
        'shipping_zone_id',
        'shipping_zone_name',
        'city',
        'address_line',
        'notes',
        'currency',
        'subtotal',
        'discount',
        'shipping',
        'total',
        'reserved_until',
        'paid_at',
        'cancelled_at',
        'invoiced_at',
        'platform_billed_at',
        'platform_fee',
    ];

    protected $hidden = ['idempotency_key'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'shipping' => 'decimal:2',
            'total' => 'decimal:2',
            'reserved_until' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'invoiced_at' => 'datetime',
            'platform_billed_at' => 'datetime',
            'platform_fee' => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function totalInMinorUnits(): int
    {
        return (int) round(((float) $this->total) * 100);
    }
}
