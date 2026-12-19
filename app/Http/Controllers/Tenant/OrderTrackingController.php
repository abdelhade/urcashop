<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\StoreSetting;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** Guest-accessible order page addressed by an unguessable token (no personal data beyond the buyer's own). */
class OrderTrackingController extends Controller
{
    public function show(string $token): InertiaResponse
    {
        $order = Order::query()
            ->where('token', $token)
            ->with(['items', 'statusHistory', 'latestPayment'])
            ->firstOrFail();

        return Inertia::render('Tenant/Storefront/OrderShow', [
            'storeSettings' => StoreSetting::current(),
            'order' => [
                ...$this->state($order),
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'shipping_zone_name' => $order->shipping_zone_name,
                'city' => $order->city,
                'address_line' => $order->address_line,
                'payment_method' => $order->payment_method,
                'payment_method_label' => Order::PAYMENT_METHOD_LABELS[$order->payment_method] ?? $order->payment_method,
                'currency' => $order->currency,
                'subtotal' => $order->subtotal,
                'shipping' => $order->shipping,
                'discount' => $order->discount,
                'total' => $order->total,
                'created_at' => $order->created_at?->toIso8601String(),
                'payment_url' => $order->status === Order::STATUS_PENDING_PAYMENT ? $order->latestPayment?->redirect_url : null,
                'items' => $order->items->map(fn ($i) => [
                    'id' => $i->id,
                    'product_name' => $i->product_name,
                    'variant_title' => $i->variant_title,
                    'sku' => $i->sku,
                    'image' => $i->product_snapshot['image'] ?? null,
                    'quantity' => $i->quantity,
                    'unit_price' => $i->unit_price,
                    'line_total' => $i->line_total,
                ]),
                'history' => $order->statusHistory->map(fn ($h) => [
                    'to_status' => $h->to_status,
                    'label' => Order::STATUS_LABELS[$h->to_status] ?? $h->to_status,
                    'note' => $h->note,
                    'at' => $h->created_at?->toIso8601String(),
                ]),
            ],
        ]);
    }

    /** Lightweight polling endpoint while waiting for the payment webhook (and HTTP fallback per FR-RT-08). */
    public function status(string $token): JsonResponse
    {
        $order = Order::query()->where('token', $token)->firstOrFail();

        return response()->json($this->state($order));
    }

    /** @return array<string, mixed> */
    private function state(Order $order): array
    {
        return [
            'number' => $order->number,
            'token' => $order->token,
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'payment_status' => $order->payment_status,
            'reserved_until' => $order->reserved_until?->toIso8601String(),
        ];
    }
}
