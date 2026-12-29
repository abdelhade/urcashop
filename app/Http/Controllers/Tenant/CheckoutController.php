<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use App\Models\StoreSetting;
use App\Models\Tenant;
use App\Payments\PaymentManager;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartService $carts,
        private readonly CheckoutService $checkout,
        private readonly PaymentManager $payments,
    ) {}

    public function show(Request $request): InertiaResponse|RedirectResponse
    {
        $tenant = tenant();
        if ($tenant instanceof Tenant && $tenant->freeLimitReached()) {
            return redirect()->route('tenant.home')->with('error', 'هذا المتجر وصل للحد الأقصى لطلبات الباقة المجانية ولا يستقبل طلبات جديدة حاليًا.');
        }

        $cart = $this->carts->current($request);
        $notices = $this->carts->refresh($cart);
        $summary = $this->carts->summary($cart);

        if ($summary['count'] === 0) {
            return redirect()->route('tenant.cart')->with('error', $notices ? implode(' ', $notices) : 'السلة فارغة.');
        }

        $settings = StoreSetting::current();
        $user = $request->user();

        return Inertia::render('Tenant/Storefront/Checkout', [
            'storeSettings' => $settings,
            'cart' => $summary,
            'notices' => $notices,
            'zones' => ShippingZone::query()->active()->get(['id', 'name', 'rate', 'free_shipping_over', 'estimated_days']),
            'paymentMethods' => collect($this->payments->available($settings))
                ->map(fn (string $key) => ['key' => $key, 'label' => Order::PAYMENT_METHOD_LABELS[$key] ?? $key])
                ->values(),
            'prefill' => [
                'customer_name' => $user?->name ?? '',
                'customer_email' => $user?->email ?? '',
                'customer_phone' => $user?->phone ?? '',
            ],
            'idempotencyKey' => (string) Str::uuid(),
            'reservationMinutes' => (int) config('plans.reservation_minutes', 15),
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'uuid'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['required', 'string', 'regex:/^\+?[0-9\s\-]{7,20}$/'],
            'customer_email' => ['nullable', 'email', 'max:190'],
            'shipping_zone_id' => ['nullable', 'integer'],
            'city' => ['nullable', 'string', 'max:120'],
            'address_line' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['required', 'string', Rule::in(['cod', 'stripe', 'paymob'])],
        ], [
            'customer_phone.regex' => 'رقم الهاتف غير صحيح.',
        ]);

        $result = $this->checkout->place(
            $this->carts->current($request),
            $data,
            $request->user(),
            $data['idempotency_key'],
        );

        if ($result['redirect']) {
            return Inertia::location($result['redirect']);
        }

        return redirect()->route('tenant.orders.show', ['token' => $result['order']->token]);
    }

    /** Quick Buy-Now modal from the product page: name, phone, address only (COD). */
    public function quickStore(Request $request): Response
    {
        $data = $request->validate([
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['required', 'string', 'regex:/^\+?[0-9\s\-]{7,20}$/'],
            'address_line' => ['required', 'string', 'max:500'],
        ], [
            'customer_name.required' => 'اكتب اسمك.',
            'customer_phone.required' => 'اكتب رقم التليفون.',
            'customer_phone.regex' => 'رقم التليفون غير صحيح.',
            'address_line.required' => 'اكتب العنوان.',
        ]);

        $variant = ProductVariant::query()->with('product')->findOrFail((int) $data['product_variant_id']);

        $cart = Cart::create([
            'session_id' => 'quick-'.Str::uuid(),
            'user_id' => $request->user()?->id,
        ]);

        $cart->items()->create([
            'product_variant_id' => $variant->id,
            'quantity' => (int) $data['quantity'],
            'unit_price' => $variant->price,
        ]);

        try {
            $result = $this->checkout->place(
                $cart,
                [
                    'customer_name' => $data['customer_name'],
                    'customer_phone' => $data['customer_phone'],
                    'address_line' => $data['address_line'],
                    'payment_method' => 'cod',
                ],
                $request->user(),
                (string) Str::uuid(),
            );
        } finally {
            $cart->delete();
        }

        return redirect()->route('tenant.orders.show', ['token' => $result['order']->token]);
    }
}
