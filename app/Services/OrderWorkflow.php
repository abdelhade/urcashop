<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Order state machine (FR-ORD-02/03/04, USER_WORKFLOW §5). */
class OrderWorkflow
{
    public const TRANSITIONS = [
        Order::STATUS_PENDING_PAYMENT => [Order::STATUS_CONFIRMED, Order::STATUS_CANCELLED],
        Order::STATUS_PENDING => [Order::STATUS_CONFIRMED, Order::STATUS_CANCELLED],
        Order::STATUS_CONFIRMED => [Order::STATUS_PROCESSING, Order::STATUS_CANCELLED],
        Order::STATUS_PROCESSING => [Order::STATUS_SHIPPED],
        Order::STATUS_SHIPPED => [Order::STATUS_DELIVERED, Order::STATUS_CANCELLED],
        Order::STATUS_DELIVERED => [Order::STATUS_REFUNDED],
        Order::STATUS_CANCELLED => [],
        Order::STATUS_REFUNDED => [],
    ];

    public function __construct(private readonly InventoryService $inventory) {}

    public function canTransition(Order $order, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$order->status] ?? [], true);
    }

    /** The forward step of the happy path; cancelling and refunding are never "next". */
    public static function nextStatus(string $status): ?string
    {
        foreach (self::TRANSITIONS[$status] ?? [] as $to) {
            if (! in_array($to, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED], true)) {
                return $to;
            }
        }

        return null;
    }

    public function advance(Order $order, ?int $userId = null): Order
    {
        $to = self::nextStatus($order->status);

        if (! $to) {
            throw new InvalidArgumentException("لا توجد حالة تالية للطلب {$order->number} ({$order->statusLabel()}).");
        }

        return $this->transition($order, $to, $userId);
    }

    /** @return bool false when the order was already invoiced */
    public function markInvoiced(Order $order, ?int $userId = null): bool
    {
        return DB::transaction(function () use ($order, $userId) {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->invoiced_at) {
                return false;
            }

            if ($locked->status === Order::STATUS_CANCELLED) {
                throw new InvalidArgumentException("لا يمكن فوترة الطلب الملغي {$locked->number}.");
            }

            $locked->update(['invoiced_at' => now()]);
            $this->record($locked, null, $locked->status, $userId, 'تمت فوترة الطلب');

            return true;
        });
    }

    /** Customer received the order: mark it delivered and, for COD, collect the payment. */
    public function markReceived(Order $order, ?int $userId = null): Order
    {
        return DB::transaction(function () use ($order, $userId) {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (in_array($locked->status, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED], true)) {
                throw new InvalidArgumentException("لا يمكن استلام الطلب {$locked->number} وهو \"{$locked->statusLabel()}\".");
            }

            if ($locked->status !== Order::STATUS_DELIVERED) {
                $locked = $this->transition($locked, Order::STATUS_DELIVERED, $userId, 'تم الاستلام', manual: true);
            }

            if ($locked->payment_method === 'cod' && $locked->payment_status !== 'paid') {
                $locked->update(['payment_status' => 'paid', 'paid_at' => now()]);
                $this->record($locked, null, $locked->status, $userId, 'تم تحصيل مبلغ الدفع عند الاستلام');
            }

            return $locked;
        });
    }

    /**
     * @param  bool  $manual  Staff action from the dashboard: any status may be set (except the current one).
     *                        Automated flows (payments, expiry) keep the strict state machine.
     */
    public function transition(Order $order, string $to, ?int $userId = null, ?string $note = null, bool $manual = false): Order
    {
        return DB::transaction(function () use ($order, $to, $userId, $note, $manual) {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            $allowed = $manual
                ? ($to !== $locked->status && array_key_exists($to, Order::STATUS_LABELS))
                : $this->canTransition($locked, $to);

            if (! $allowed) {
                throw new InvalidArgumentException(
                    "لا يمكن تغيير حالة الطلب من \"{$locked->statusLabel()}\" إلى \"".(Order::STATUS_LABELS[$to] ?? $to).'".'
                );
            }

            $from = $locked->status;
            $attributes = ['status' => $to];

            // Reopening a cancelled order: take its stock back (fails if no longer available).
            if ($from === Order::STATUS_CANCELLED && $to !== Order::STATUS_CANCELLED) {
                try {
                    $this->inventory->restore($locked, "إعادة فتح الطلب {$locked->number}");
                } catch (InsufficientStockException $e) {
                    throw new InvalidArgumentException('تعذّر إعادة فتح الطلب: '.$e->getMessage());
                }
                $attributes['cancelled_at'] = null;
            }

            if (! in_array($to, [Order::STATUS_PENDING, Order::STATUS_PENDING_PAYMENT, Order::STATUS_CANCELLED], true)) {
                $this->inventory->commit($locked);
                $attributes['reserved_until'] = null;
            }

            if ($to === Order::STATUS_CANCELLED) {
                $this->inventory->release($locked, $note ?? "إلغاء الطلب {$locked->number}");
                $attributes['cancelled_at'] = now();
                $attributes['reserved_until'] = null;
            }

            $locked->update($attributes);
            $this->record($locked, $from, $to, $userId, $note);

            return $locked;
        });
    }

    public function record(Order $order, ?string $from, string $to, ?int $userId = null, ?string $note = null): void
    {
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'user_id' => $userId,
            'note' => $note,
        ]);
    }
}
