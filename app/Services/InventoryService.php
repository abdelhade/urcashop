<?php

namespace App\Services;

use App\Events\LowStockDetected;
use App\Events\StockUpdated;
use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\StockReservation;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reservation model: a hold decrements `stock` immediately (so the storefront and
 * StockUpdated always show what is really purchasable) and is recorded in
 * stock_reservations. Releasing a hold puts the quantity back; committing it
 * just marks the hold permanent (FR-INV-02/03/04).
 */
class InventoryService
{
    public function setStock(
        ProductVariant $variant,
        int $newStock,
        string $reason = 'manual_adjustment',
        ?int $userId = null,
        ?string $note = null,
    ): ProductVariant {
        if ($newStock < 0) {
            throw new InvalidArgumentException('لا يمكن أن تكون كمية المخزون سالبة.');
        }

        return DB::transaction(function () use ($variant, $newStock, $reason, $userId, $note) {
            $locked = $this->lock($variant->id);

            return $this->apply($locked, $newStock, $reason, $userId, $note);
        });
    }

    /**
     * Hold stock for every line of an order. Must run inside the checkout transaction.
     *
     * @param  array<int, int>  $quantities  variant id => quantity
     *
     * @throws InsufficientStockException
     */
    public function reserve(Order $order, array $quantities, ?CarbonInterface $expiresAt): void
    {
        // Lock in id order so concurrent checkouts can't deadlock each other.
        ksort($quantities);

        foreach ($quantities as $variantId => $quantity) {
            $locked = $this->lock($variantId);
            $tracked = (bool) ($locked->product?->track_inventory ?? true);

            if ($tracked) {
                if ($locked->stock < $quantity) {
                    throw new InsufficientStockException(
                        $locked->id,
                        $this->label($locked),
                        $locked->stock,
                        $quantity,
                    );
                }

                $this->apply($locked, $locked->stock - $quantity, 'reservation', $order->user_id, "حجز للطلب {$order->number}");
            }

            StockReservation::create([
                'order_id' => $order->id,
                'product_variant_id' => $locked->id,
                'quantity' => $quantity,
                'status' => StockReservation::STATUS_ACTIVE,
                'expires_at' => $expiresAt,
            ]);
        }
    }

    /** Return held or committed quantities to stock (payment failed, hold expired, order cancelled). */
    public function release(Order $order, string $note): void
    {
        DB::transaction(function () use ($order, $note) {
            $reservations = StockReservation::query()
                ->where('order_id', $order->id)
                ->whereIn('status', [StockReservation::STATUS_ACTIVE, StockReservation::STATUS_COMMITTED])
                ->orderBy('product_variant_id')
                ->lockForUpdate()
                ->get();

            foreach ($reservations as $reservation) {
                $locked = $this->lock($reservation->product_variant_id);

                if ($locked->product?->track_inventory ?? true) {
                    $this->apply($locked, $locked->stock + $reservation->quantity, 'reservation_released', null, $note);
                }

                $reservation->update(['status' => StockReservation::STATUS_RELEASED]);
            }
        });
    }

    /**
     * Re-take stock for a previously released (cancelled) order, e.g. when staff reopen it.
     *
     * @throws InsufficientStockException
     */
    public function restore(Order $order, string $note): void
    {
        DB::transaction(function () use ($order, $note) {
            $reservations = StockReservation::query()
                ->where('order_id', $order->id)
                ->where('status', StockReservation::STATUS_RELEASED)
                ->orderBy('product_variant_id')
                ->lockForUpdate()
                ->get();

            foreach ($reservations as $reservation) {
                $locked = $this->lock($reservation->product_variant_id);

                if ($locked->product?->track_inventory ?? true) {
                    if ($locked->stock < $reservation->quantity) {
                        throw new InsufficientStockException(
                            $locked->id,
                            $this->label($locked),
                            $locked->stock,
                            $reservation->quantity,
                        );
                    }

                    $this->apply($locked, $locked->stock - $reservation->quantity, 'reservation', null, $note);
                }

                $reservation->update(['status' => StockReservation::STATUS_COMMITTED, 'expires_at' => null]);
            }
        });
    }

    /** Make the hold permanent (order confirmed / paid). Stock was already deducted at reserve time. */
    public function commit(Order $order): void
    {
        StockReservation::query()
            ->where('order_id', $order->id)
            ->where('status', StockReservation::STATUS_ACTIVE)
            ->update(['status' => StockReservation::STATUS_COMMITTED, 'expires_at' => null]);
    }

    private function label(ProductVariant $variant): string
    {
        $name = (string) ($variant->product?->name ?? $variant->sku);

        return in_array($variant->title, ['', 'افتراضي', 'Default'], true) ? $name : "{$name} — {$variant->title}";
    }

    private function lock(int $variantId): ProductVariant
    {
        /** @var ProductVariant */
        return ProductVariant::query()->with('product')->lockForUpdate()->findOrFail($variantId);
    }

    private function apply(ProductVariant $locked, int $newStock, string $reason, ?int $userId, ?string $note): ProductVariant
    {
        $delta = $newStock - $locked->stock;

        if ($delta === 0) {
            return $locked;
        }

        $locked->update(['stock' => $newStock]);

        StockMovement::create([
            'product_variant_id' => $locked->id,
            'user_id' => $userId,
            'quantity_change' => $delta,
            'stock_after' => $newStock,
            'reason' => $reason,
            'note' => $note,
        ]);

        $tenantId = (string) tenant('id');
        $trackInventory = (bool) ($locked->product?->track_inventory ?? true);

        StockUpdated::dispatch(
            $tenantId,
            $locked->product_id,
            $locked->id,
            $newStock,
            $locked->inStock($trackInventory),
        );

        if ($trackInventory && $delta < 0 && $newStock <= $locked->low_stock_threshold) {
            LowStockDetected::dispatch(
                $tenantId,
                $locked->product_id,
                (string) ($locked->product?->name ?? ''),
                $locked->id,
                $locked->sku,
                $newStock,
                $locked->low_stock_threshold,
            );
        }

        return $locked;
    }
}
