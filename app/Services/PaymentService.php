<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\StoreSetting;
use App\Payments\PaymentManager;
use App\Payments\WebhookResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Applies verified gateway outcomes to payments and orders. Every method is idempotent. */
class PaymentService
{
    public function __construct(
        private readonly OrderWorkflow $workflow,
        private readonly InventoryService $inventory,
        private readonly PaymentManager $payments,
    ) {}

    public function handleWebhook(string $gatewayKey, WebhookResult $result): void
    {
        if ($result->outcome === WebhookResult::IGNORED || ! $result->reference) {
            return;
        }

        $payment = Payment::query()
            ->where('gateway', $gatewayKey)
            ->where('reference', $result->reference)
            ->latest('id')
            ->first();

        if (! $payment) {
            Log::info('Webhook for unknown payment reference', ['gateway' => $gatewayKey, 'reference' => $result->reference]);

            return;
        }

        if ($result->outcome === WebhookResult::PAID) {
            $this->markPaid($payment, $result->amountMinor, $result->payload);
        } else {
            $this->markFailed($payment, 'فشل الدفع عبر البوابة', $result->payload);
        }
    }

    /** @param  array<string, mixed>  $payload */
    public function markPaid(Payment $payment, ?int $amountMinor = null, array $payload = []): void
    {
        DB::transaction(function () use ($payment, $amountMinor, $payload) {
            /** @var Payment $locked */
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $order = $locked->order;

            if ($locked->status === Payment::STATUS_PAID) {
                return;
            }

            if ($amountMinor !== null && $amountMinor !== $order->totalInMinorUnits()) {
                Log::warning('Payment amount mismatch', ['payment' => $locked->id, 'expected' => $order->totalInMinorUnits(), 'got' => $amountMinor]);
                $this->workflow->record($order, $order->status, $order->status, null, 'تنبيه: المبلغ المدفوع لا يطابق إجمالي الطلب — يحتاج مراجعة');
                $locked->update(['payload' => $payload]);

                return;
            }

            $locked->update(['status' => Payment::STATUS_PAID, 'paid_at' => now(), 'payload' => $payload]);
            $order->update(['payment_status' => 'paid', 'paid_at' => now()]);

            if ($order->status === Order::STATUS_PENDING_PAYMENT) {
                $this->workflow->transition($order, Order::STATUS_CONFIRMED, null, 'تم تأكيد الدفع عبر Webhook');

                return;
            }

            if ($order->status === Order::STATUS_CANCELLED) {
                // Paid after the hold expired: take the stock again if it's still there.
                $this->reviveLatePaidOrder($order);
            }
        });
    }

    /** @param  array<string, mixed>  $payload */
    public function markFailed(Payment $payment, string $note, array $payload = []): void
    {
        DB::transaction(function () use ($payment, $note, $payload) {
            /** @var Payment $locked */
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->status !== Payment::STATUS_PENDING) {
                return;
            }

            $locked->update(['status' => Payment::STATUS_FAILED, 'payload' => $payload ?: $locked->payload]);
            $order = $locked->order;

            if ($order->status === Order::STATUS_PENDING_PAYMENT) {
                $order->update(['payment_status' => 'failed']);
                $this->workflow->transition($order, Order::STATUS_CANCELLED, null, $note);
            }
        });
    }

    /** FR-INV-02: cancel online orders whose stock hold ran out. Returns how many were expired. */
    public function expireStaleOrders(): int
    {
        $settings = StoreSetting::current();
        $expired = 0;

        Order::query()
            ->where('status', Order::STATUS_PENDING_PAYMENT)
            ->whereNotNull('reserved_until')
            ->where('reserved_until', '<', now())
            ->with('latestPayment')
            ->each(function (Order $order) use ($settings, &$expired) {
                $payment = $order->latestPayment;

                if ($payment) {
                    $this->payments->gateway($payment->gateway)->cancel($payment, $settings);
                    $this->markFailed($payment, 'انتهت مهلة الدفع وتم تحرير المخزون المحجوز');
                } else {
                    $this->workflow->transition($order, Order::STATUS_CANCELLED, null, 'انتهت مهلة الدفع');
                }

                $expired++;
            });

        return $expired;
    }

    private function reviveLatePaidOrder(Order $order): void
    {
        $quantities = $order->items()
            ->whereNotNull('product_variant_id')
            ->pluck('quantity', 'product_variant_id')
            ->map(fn ($q) => (int) $q)
            ->all();

        try {
            DB::transaction(function () use ($order, $quantities) {
                $this->inventory->reserve($order, $quantities, null);
                $this->inventory->commit($order);
                $order->update(['status' => Order::STATUS_CONFIRMED, 'cancelled_at' => null]);
                $this->workflow->record($order, Order::STATUS_CANCELLED, Order::STATUS_CONFIRMED, null, 'وصل الدفع بعد انتهاء المهلة وتمت إعادة حجز المخزون');
            });
        } catch (InsufficientStockException $e) {
            $this->workflow->record($order, Order::STATUS_CANCELLED, Order::STATUS_CANCELLED, null, 'وصل الدفع بعد انتهاء المهلة والمخزون لم يعد كافيًا — يجب استرداد المبلغ للعميل');
        }
    }
}
