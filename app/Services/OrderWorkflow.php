<?php

namespace App\Services;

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

    public function transition(Order $order, string $to, ?int $userId = null, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $to, $userId, $note) {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! $this->canTransition($locked, $to)) {
                throw new InvalidArgumentException(
                    "لا يمكن تغيير حالة الطلب من \"{$locked->statusLabel()}\" إلى \"".(Order::STATUS_LABELS[$to] ?? $to).'".'
                );
            }

            $from = $locked->status;
            $attributes = ['status' => $to];

            if ($to === Order::STATUS_CONFIRMED) {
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
