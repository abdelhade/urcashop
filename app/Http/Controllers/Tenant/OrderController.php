<?php

namespace App\Http\Controllers\Tenant;

use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Tenant;
use App\Services\InventoryService;
use App\Services\OrderWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use InvalidArgumentException;

class OrderController extends Controller
{
    public const BULK_ACTIONS = [
        'status' => 'تغيير الحالة',
        'next' => 'انتقال للتالي',
        'invoice' => 'فوترة',
        'receive' => 'استلام',
    ];

    /** Customer details stay hidden while a prepaid/invoice/annual obligation is unsettled. */
    private function customerDataLocked(): bool
    {
        $tenant = tenant();

        return $tenant instanceof Tenant && $tenant->customerDataLocked();
    }

    private function lockReason(): ?string
    {
        $tenant = tenant();

        return $tenant instanceof Tenant ? $tenant->lockReason() : null;
    }

    public function index(Request $request): InertiaResponse
    {
        $status = (string) $request->query('status', '');
        $method = (string) $request->query('payment_method', '');
        $search = trim((string) $request->query('search', ''));
        $locked = $this->customerDataLocked();

        $orders = Order::query()
            ->withCount('items')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($method !== '', fn ($q) => $q->where('payment_method', $method))
            ->when($search !== '', function ($q) use ($search, $locked) {
                $q->where(function ($w) use ($search, $locked) {
                    $w->where('number', 'like', "%{$search}%");

                    if (! $locked) {
                        $w->orWhere('customer_name', 'like', "%{$search}%")
                            ->orWhere('customer_phone', 'like', "%{$search}%");
                    }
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
                'next_statuses' => OrderWorkflow::TRANSITIONS[$o->status] ?? [],
                'next_status' => OrderWorkflow::nextStatus($o->status),
                'invoiced_at' => $o->invoiced_at?->toIso8601String(),
                'payment_method' => $o->payment_method,
                'payment_status' => $o->payment_status,
                'customer_name' => $locked ? 'بيانات العميل مخفية' : $o->customer_name,
                'customer_phone' => $locked ? '••••••••' : $o->customer_phone,
                'items_count' => $o->items_count,
                'total' => $o->total,
                'currency' => $o->currency,
                'created_at' => $o->created_at?->toIso8601String(),
            ]);

        $counts = Order::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return Inertia::render('Tenant/Dashboard/Orders/Index', [
            'orders' => Inertia::scroll($orders),
            'filters' => ['status' => $status, 'payment_method' => $method, 'search' => $search],
            'statusLabels' => Order::STATUS_LABELS,
            'methodLabels' => Order::PAYMENT_METHOD_LABELS,
            'statusCounts' => $counts,
            'customerDataLocked' => $locked,
            'lockReason' => $locked ? $this->lockReason() : null,
        ]);
    }

    public function updateStatus(Request $request, Order $order, OrderWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(array_keys(Order::STATUS_LABELS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $workflow->transition($order, $data['status'], $request->user()?->id, $data['note'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "تم تغيير حالة الطلب {$order->number} إلى \"".Order::STATUS_LABELS[$data['status']].'".');
    }

    /** Applies one action to each selected order independently; failures are reported, not rolled back. */
    public function bulk(Request $request, OrderWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(self::BULK_ACTIONS))],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'status' => ['required_if:action,status', 'nullable', 'string', Rule::in(array_keys(Order::STATUS_LABELS))],
        ]);

        $userId = $request->user()?->id;
        $done = 0;
        $skipped = 0;
        $errors = [];

        foreach (Order::query()->whereIn('id', $data['ids'])->orderBy('id')->get() as $order) {
            try {
                $changed = match ($data['action']) {
                    'status' => $order->status === $data['status']
                        ? false
                        : (bool) $workflow->transition($order, $data['status'], $userId, null, manual: true),
                    'next' => (bool) $workflow->advance($order, $userId),
                    'invoice' => $workflow->markInvoiced($order, $userId),
                    'receive' => (bool) $workflow->markReceived($order, $userId),
                };
                $changed ? $done++ : $skipped++;
            } catch (InvalidArgumentException|InsufficientStockException $e) {
                $errors[] = $e->getMessage();
            }
        }

        $label = self::BULK_ACTIONS[$data['action']];
        $summary = "{$label}: تم تنفيذ {$done} طلب".($skipped ? "، وتخطي {$skipped} بدون تغيير" : '').'.';

        if ($errors) {
            $shown = array_slice($errors, 0, 3);
            $more = count($errors) > 3 ? ' (+'.(count($errors) - 3).' أخرى)' : '';

            return back()->with($done ? 'success' : 'error', $summary.' تعذّر '.count($errors).' طلب: '.implode(' ', $shown).$more);
        }

        return back()->with('success', $summary);
    }

    /** Full edit from the order page: any status, customer data, payment state, totals and line items. */
    public function update(Request $request, Order $order, OrderWorkflow $workflow, InventoryService $inventory): RedirectResponse
    {
        if ($this->customerDataLocked()) {
            return back()->with('error', $this->lockReason() ?? 'بيانات العملاء مخفية حاليًا؛ لا يمكن تعديل الطلب.');
        }

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(array_keys(Order::STATUS_LABELS))],
            'note' => ['nullable', 'string', 'max:500'],
            'payment_status' => ['required', Rule::in(['unpaid', 'pending', 'paid', 'failed'])],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['required', 'string', 'max:30'],
            'customer_email' => ['nullable', 'email', 'max:190'],
            'shipping_zone_name' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'address_line' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'shipping' => ['required', 'numeric', 'min:0'],
            'discount' => ['required', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $userId = $request->user()?->id;

        try {
            DB::transaction(function () use ($data, $order, $workflow, $inventory, $userId) {
                /** @var Order $locked */
                $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
                $items = $locked->items()->get()->keyBy('id');
                $changes = [];

                $kept = 0;
                foreach ($data['items'] as $row) {
                    $item = $items->get((int) $row['id']);
                    if (! $item) {
                        throw new InvalidArgumentException('بند غير موجود في هذا الطلب.');
                    }

                    $qty = (int) $row['quantity'];
                    $price = round((float) $row['unit_price'], 2);

                    if ($item->product_variant_id && $qty !== $item->quantity) {
                        $inventory->adjustReservation($locked, (int) $item->product_variant_id, $qty, "تعديل الطلب {$locked->number}");
                    }

                    if ($qty === 0) {
                        $item->delete();
                        $changes[] = "حذف {$item->product_name}";

                        continue;
                    }

                    $kept++;
                    if ($qty !== $item->quantity || (float) $item->unit_price !== $price) {
                        $changes[] = "{$item->product_name}: {$item->quantity}×{$item->unit_price} ← {$qty}×{$price}";
                    }
                    $item->update(['quantity' => $qty, 'unit_price' => $price, 'line_total' => round($qty * $price, 2)]);
                }

                if ($kept === 0) {
                    throw new InvalidArgumentException('يجب أن يحتوي الطلب على منتج واحد على الأقل. لإلغاء الطلب غيّر حالته إلى "ملغي".');
                }

                $subtotal = round((float) $locked->items()->sum('line_total'), 2);
                $discount = round((float) $data['discount'], 2);
                $shipping = round((float) $data['shipping'], 2);

                $paidAt = $locked->paid_at;
                if ($data['payment_status'] === 'paid' && ! $paidAt) {
                    $paidAt = now();
                } elseif ($data['payment_status'] !== 'paid') {
                    $paidAt = null;
                }

                $locked->update([
                    'customer_name' => $data['customer_name'],
                    'customer_phone' => $data['customer_phone'],
                    'customer_email' => $data['customer_email'] ?? null,
                    'shipping_zone_name' => $data['shipping_zone_name'] ?? null,
                    'city' => $data['city'] ?? null,
                    'address_line' => $data['address_line'],
                    'notes' => $data['notes'] ?? null,
                    'payment_status' => $data['payment_status'],
                    'paid_at' => $paidAt,
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'shipping' => $shipping,
                    'total' => max(0, round($subtotal - $discount + $shipping, 2)),
                ]);

                if ($changes) {
                    $workflow->record($locked, null, $locked->status, $userId, 'تعديل بنود الطلب: '.implode('، ', $changes));
                }

                if ($data['status'] !== $locked->status) {
                    $workflow->transition($locked, $data['status'], $userId, $data['note'] ?? null, manual: true);
                }
            });
        } catch (InvalidArgumentException|InsufficientStockException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', "تم حفظ تعديلات الطلب {$order->number}.");
    }

    public function show(Order $order): InertiaResponse
    {
        $order->load(['items.product.primaryImage', 'statusHistory.user:id,name', 'payments', 'reservations']);
        $locked = $this->customerDataLocked();

        $customer = $locked ? [
            'customer_name' => 'بيانات العميل مخفية',
            'customer_phone' => '••••••••',
            'customer_email' => null,
            'shipping_zone_name' => null,
            'city' => null,
            'address_line' => 'مخفية',
            'notes' => null,
        ] : [];

        return Inertia::render('Tenant/Dashboard/Orders/Show', [
            'statusLabels' => Order::STATUS_LABELS,
            'customerDataLocked' => $locked,
            'lockReason' => $locked ? $this->lockReason() : null,
            'order' => [
                ...$order->toArray(),
                ...$customer,
                'status_label' => $order->statusLabel(),
                'payment_method_label' => Order::PAYMENT_METHOD_LABELS[$order->payment_method] ?? $order->payment_method,
                'items' => $order->items->map(fn ($item) => [
                    ...$item->toArray(),
                    'image_url' => $item->product?->primaryImage?->url ?? ($item->product_snapshot['image'] ?? null),
                ]),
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
