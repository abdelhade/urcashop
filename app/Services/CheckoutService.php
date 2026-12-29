<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ShippingZone;
use App\Models\StoreSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Payments\PaymentInitiationException;
use App\Payments\PaymentManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        private readonly CartService $carts,
        private readonly InventoryService $inventory,
        private readonly OrderWorkflow $workflow,
        private readonly PaymentManager $payments,
        private readonly PaymentService $paymentService,
    ) {}

    /**
     * Totals are always computed here, on the server, from current DB prices (FR-CHK-02).
     *
     * @return array{subtotal: float, shipping: float, discount: float, total: float, zone: ?ShippingZone}
     */
    public function quote(Cart $cart, ?int $zoneId): array
    {
        $subtotal = (float) $this->carts->summary($cart)['subtotal'];
        $zone = $zoneId ? ShippingZone::query()->active()->find($zoneId) : null;
        $shipping = $zone?->costFor($subtotal) ?? 0.0;

        return [
            'subtotal' => $subtotal,
            'shipping' => $shipping,
            'discount' => 0.0,
            'total' => round($subtotal + $shipping, 2),
            'zone' => $zone,
        ];
    }

    /**
     * Turn the cart into an order, hold the stock, and start the payment.
     *
     * @param  array{customer_name: string, customer_phone: string, customer_email?: ?string, shipping_zone_id?: ?int, city?: ?string, address_line: string, notes?: ?string, payment_method: string}  $data
     * @return array{order: Order, redirect: ?string}
     *
     * @throws ValidationException
     */
    public function place(Cart $cart, array $data, ?User $user, string $idempotencyKey): array
    {
        // FR-CHK-04: a double-submit returns the order created by the first click.
        if ($existing = Order::query()->where('idempotency_key', $idempotencyKey)->first()) {
            return ['order' => $existing, 'redirect' => $this->pendingRedirect($existing)];
        }

        // Free plan: once the lifetime completed-order cap is reached the store
        // stops taking new orders until the merchant upgrades its plan.
        $tenant = tenant();
        if ($tenant instanceof Tenant && $tenant->freeLimitReached()) {
            throw ValidationException::withMessages(['cart' => 'هذا المتجر وصل للحد الأقصى لطلبات الباقة المجانية ولا يستقبل طلبات جديدة حاليًا.']);
        }

        $settings = StoreSetting::current();

        if (! in_array($data['payment_method'], $this->payments->available($settings), true)) {
            throw ValidationException::withMessages(['payment_method' => 'طريقة الدفع المختارة غير متاحة حاليًا.']);
        }

        // FR-CRT-03: re-check prices and stock when checkout starts; stop if anything changed.
        if ($notices = $this->carts->refresh($cart)) {
            // One message: Inertia only surfaces the first message per field.
            throw ValidationException::withMessages(['cart' => implode(' • ', $notices).' — راجع الطلب ثم أكّد مرة أخرى.']);
        }

        $summary = $this->carts->summary($cart);
        if ($summary['count'] === 0) {
            throw ValidationException::withMessages(['cart' => 'السلة فارغة.']);
        }

        $hasZones = ShippingZone::query()->active()->exists();
        $quote = $this->quote($cart, $data['shipping_zone_id'] ?? null);
        if ($hasZones && ! $quote['zone']) {
            throw ValidationException::withMessages(['shipping_zone_id' => 'اختر منطقة الشحن.']);
        }

        $gateway = $this->payments->gateway($data['payment_method']);

        try {
            $order = DB::transaction(function () use ($cart, $data, $user, $idempotencyKey, $settings, $summary, $quote, $gateway) {
                $order = Order::create([
                    'token' => Str::random(40),
                    'idempotency_key' => $idempotencyKey,
                    'user_id' => $user?->id,
                    'status' => $gateway->isOnline() ? Order::STATUS_PENDING_PAYMENT : Order::STATUS_PENDING,
                    'payment_method' => $gateway->key(),
                    'payment_status' => 'unpaid',
                    'customer_name' => $data['customer_name'],
                    'customer_phone' => $data['customer_phone'],
                    'customer_email' => $data['customer_email'] ?? null,
                    'shipping_zone_id' => $quote['zone']?->id,
                    'shipping_zone_name' => $quote['zone']?->name,
                    'city' => $data['city'] ?? null,
                    'address_line' => $data['address_line'],
                    'notes' => $data['notes'] ?? null,
                    'currency' => $settings->currency,
                    'subtotal' => $quote['subtotal'],
                    'discount' => $quote['discount'],
                    'shipping' => $quote['shipping'],
                    'total' => $quote['total'],
                    'reserved_until' => $gateway->isOnline()
                        ? now()->addMinutes((int) config('plans.reservation_minutes', 15))
                        : null,
                ]);

                // FR-ORD-01: readable, unique per store.
                $order->update(['number' => '#'.(1000 + $order->id)]);

                $quantities = [];
                foreach ($summary['items'] as $line) {
                    $order->items()->create([
                        'product_variant_id' => $line['variant_id'],
                        'product_id' => $line['product_id'],
                        'product_name' => $line['product_name'],
                        'variant_title' => $line['variant_title'],
                        'sku' => $line['sku'],
                        'product_snapshot' => [
                            'slug' => $line['product_slug'],
                            'image' => $line['image'],
                        ],
                        'quantity' => $line['quantity'],
                        'unit_price' => $line['unit_price'],
                        'line_total' => $line['line_total'],
                    ]);
                    $quantities[$line['variant_id']] = ($quantities[$line['variant_id']] ?? 0) + $line['quantity'];
                }

                $this->inventory->reserve($order, $quantities, $order->reserved_until);
                $this->workflow->record($order, null, $order->status, $user?->id, 'تم إنشاء الطلب');

                $order->payments()->create([
                    'gateway' => $gateway->key(),
                    'status' => Payment::STATUS_PENDING,
                    'amount' => $order->total,
                    'currency' => $order->currency,
                ]);

                $cart->items()->delete();

                return $order;
            });
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages(['cart' => [$e->getMessage()]]);
        } catch (UniqueConstraintViolationException) {
            $existing = Order::query()->where('idempotency_key', $idempotencyKey)->firstOrFail();

            return ['order' => $existing, 'redirect' => $this->pendingRedirect($existing)];
        }

        if (! $gateway->isOnline()) {
            return ['order' => $order, 'redirect' => null];
        }

        $payment = $order->payments()->latest('id')->first();

        try {
            $redirect = $gateway->initiate($order, $payment, $settings);
        } catch (PaymentInitiationException $e) {
            $this->paymentService->markFailed($payment, 'تعذر بدء الدفع: '.$e->getMessage());

            throw ValidationException::withMessages(['payment_method' => $e->getMessage()]);
        }

        return ['order' => $order->fresh(), 'redirect' => $redirect];
    }

    private function pendingRedirect(Order $order): ?string
    {
        if ($order->status !== Order::STATUS_PENDING_PAYMENT) {
            return null;
        }

        return $order->latestPayment?->redirect_url;
    }
}
