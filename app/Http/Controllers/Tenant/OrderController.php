<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use InvalidArgumentException;

class OrderController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $status = (string) $request->query('status', '');
        $method = (string) $request->query('payment_method', '');
        $search = trim((string) $request->query('search', ''));

        $orders = Order::query()
            ->withCount('items')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($method !== '', fn ($q) => $q->where('payment_method', $method))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Order $o) => [
                'id' => $o->id,
                'number' => $o->number,
                'status' => $o->status,
                'status_label' => $o->statusLabel(),
                'next_statuses' => array_values(array_diff(array_keys(Order::STATUS_LABELS), [$o->status])),
                'payment_method' => $o->payment_method,
                'payment_status' => $o->payment_status,
                'customer_name' => $o->customer_name,
                'customer_phone' => $o->customer_phone,
                'items_count' => $o->items_count,
                'total' => $o->total,
                'currency' => $o->currency,
                'created_at' => $o->created_at?->toIso8601String(),
            ]);

        $counts = Order::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return Inertia::render('Tenant/Dashboard/Orders/Index', [
            'orders' => $orders,
            'filters' => ['status' => $status, 'payment_method' => $method, 'search' => $search],
            'statusLabels' => Order::STATUS_LABELS,
            'methodLabels' => Order::PAYMENT_METHOD_LABELS,
            'statusCounts' => $counts,
        ]);
    }

    public function updateStatus(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(array_keys(Order::STATUS_LABELS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $workflow->transition($order, $data['status'], $request->user()?->id, $data['note'] ?? null, manual: true);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "تم تغيير حالة الطلب {$order->number} إلى \"".Order::STATUS_LABELS[$data['status']].'".');
    }

    public function show(Order $order): InertiaResponse
    {
        $order->load(['items', 'statusHistory.user:id,name', 'payments', 'reservations']);

        return Inertia::render('Tenant/Dashboard/Orders/Show', [
            'order' => [
                ...$order->toArray(),
                'status_label' => $order->statusLabel(),
                'payment_method_label' => Order::PAYMENT_METHOD_LABELS[$order->payment_method] ?? $order->payment_method,
                'history' => $order->statusHistory->map(fn ($h) => [
                    'id' => $h->id,
                    'from' => $h->from_status ? (Order::STATUS_LABELS[$h->from_status] ?? $h->from_status) : null,
                    'to' => Order::STATUS_LABELS[$h->to_status] ?? $h->to_status,
                    'note' => $h->note,
                    'user' => $h->user?->name,
                    'at' => $h->created_at?->toIso8601String(),
                ]),
                'payments' => $order->payments->map(fn ($p) => [
                    'id' => $p->id,
                    'gateway' => $p->gateway,
                    'reference' => $p->reference,
                    'status' => $p->status,
                    'amount' => $p->amount,
                    'paid_at' => $p->paid_at?->toIso8601String(),
                    'created_at' => $p->created_at?->toIso8601String(),
                ]),
            ],
        ]);
    }
}
