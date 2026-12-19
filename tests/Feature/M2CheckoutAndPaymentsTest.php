<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use App\Models\StockReservation;
use App\Models\StoreSetting;
use App\Models\User;
use App\Payments\Gateways\PaymobGateway;
use App\Payments\Gateways\StripeGateway;
use App\Payments\InvalidWebhookSignature;
use App\Payments\PaymentManager;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\InventoryService;
use App\Services\PaymentService;
use App\Exceptions\InsufficientStockException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class M2CheckoutAndPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--path' => database_path('migrations/tenant'), '--realpath' => true]);

        // Plan checks read tenant(); outside a tenant context we allow online gateways explicitly.
        $this->app->instance(PaymentManager::class, new class extends PaymentManager
        {
            protected function onlineGatewaysAllowed(): bool
            {
                return true;
            }
        });

        $product = Product::create(['name' => 'قميص', 'slug' => 'shirt', 'status' => 'active', 'track_inventory' => true]);
        $this->variant = ProductVariant::create([
            'product_id' => $product->id,
            'title' => 'افتراضي',
            'sku' => 'SH-1',
            'price' => 100,
            'stock' => 5,
            'low_stock_threshold' => 1,
            'is_default' => true,
        ]);

        ShippingZone::create(['name' => 'القاهرة', 'rate' => 50, 'free_shipping_over' => 1000, 'is_active' => true]);
        StoreSetting::current()->update(['currency' => 'EGP', 'cod_enabled' => true]);
    }

    public function test_cod_checkout_computes_totals_on_server_and_holds_stock(): void
    {
        $cart = $this->cartWith(2);

        $result = $this->checkout()->place($cart, $this->address('cod'), null, (string) Str::uuid());
        $order = $result['order'];

        $this->assertNull($result['redirect']);
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertSame('#'.(1000 + $order->id), $order->number);
        $this->assertSame('200.00', (string) $order->subtotal);
        $this->assertSame('50.00', (string) $order->shipping);
        $this->assertSame('250.00', (string) $order->total);
        $this->assertSame(3, $this->variant->fresh()->stock);
        $this->assertDatabaseHas('stock_reservations', ['order_id' => $order->id, 'quantity' => 2, 'status' => 'active', 'expires_at' => null]);
        $this->assertDatabaseHas('stock_movements', ['product_variant_id' => $this->variant->id, 'quantity_change' => -2, 'reason' => 'reservation']);
        $this->assertSame(0, $cart->items()->count());
        $this->assertSame('قميص', $order->items()->first()->product_name);
    }

    public function test_double_submit_with_same_idempotency_key_returns_the_first_order(): void
    {
        $key = (string) Str::uuid();
        $first = $this->checkout()->place($this->cartWith(1), $this->address('cod'), null, $key)['order'];
        $second = $this->checkout()->place($this->cartWith(1), $this->address('cod'), null, $key)['order'];

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Order::count());
        $this->assertSame(4, $this->variant->fresh()->stock);
    }

    public function test_cart_refresh_reports_price_and_stock_changes_and_checkout_stops(): void
    {
        $cart = $this->cartWith(3);
        $this->variant->update(['price' => 120, 'stock' => 1]);

        try {
            $this->checkout()->place($cart, $this->address('cod'), null, (string) Str::uuid());
            $this->fail('Checkout should stop when the cart changed.');
        } catch (ValidationException $e) {
            $message = $e->errors()['cart'][0];
            $this->assertStringContainsString('تم تعديل كمية', $message);
            $this->assertStringContainsString('تغيّر سعر', $message);
        }

        $item = $cart->items()->first();
        $this->assertSame(1, $item->quantity);
        $this->assertSame('120.00', (string) $item->unit_price);
        $this->assertSame(0, Order::count());
    }

    public function test_reservation_refuses_to_oversell(): void
    {
        $order = Order::create([
            'token' => Str::random(40), 'idempotency_key' => (string) Str::uuid(), 'status' => 'pending',
            'payment_method' => 'cod', 'customer_name' => 'x', 'customer_phone' => '0100', 'address_line' => 'x',
            'currency' => 'EGP', 'subtotal' => 0, 'total' => 0,
        ]);

        $this->expectException(InsufficientStockException::class);

        try {
            app(InventoryService::class)->reserve($order, [$this->variant->id => 6], null);
        } finally {
            $this->assertSame(5, $this->variant->fresh()->stock);
        }
    }

    public function test_stripe_checkout_then_signed_webhook_confirms_order(): void
    {
        StoreSetting::current()->update(['stripe_enabled' => true, 'stripe_secret_key' => 'sk_test_x', 'stripe_webhook_secret' => 'whsec_test']);
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'])]);

        $result = $this->checkout()->place($this->cartWith(2), $this->address('stripe'), null, (string) Str::uuid());
        $order = $result['order'];

        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_1', $result['redirect']);
        $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->status);
        $this->assertNotNull($order->reserved_until);
        Http::assertSent(fn ($r) => $r['line_items'][0]['price_data']['unit_amount'] === 25000 && $r['line_items'][0]['price_data']['currency'] === 'egp');

        $payload = json_encode([
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_test_1', 'payment_status' => 'paid', 'amount_total' => 25000]],
        ]);

        $forged = $this->stripeRequest($payload, 'whsec_wrong');
        try {
            app(StripeGateway::class)->parseWebhook($forged, StoreSetting::current());
            $this->fail('Forged signature must be rejected.');
        } catch (InvalidWebhookSignature) {
            $this->assertSame(Order::STATUS_PENDING_PAYMENT, $order->fresh()->status);
        }

        $webhook = app(StripeGateway::class)->parseWebhook($this->stripeRequest($payload, 'whsec_test'), StoreSetting::current());
        app(PaymentService::class)->handleWebhook('stripe', $webhook);
        app(PaymentService::class)->handleWebhook('stripe', $webhook); // replay is harmless

        $order->refresh();
        $this->assertSame(Order::STATUS_CONFIRMED, $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame(3, $this->variant->fresh()->stock);
        $this->assertSame(StockReservation::STATUS_COMMITTED, $order->reservations()->first()->status);
        $this->assertSame(2, $order->statusHistory()->count());
    }

    public function test_paymob_failed_transaction_cancels_order_and_releases_stock(): void
    {
        StoreSetting::current()->update([
            'paymob_enabled' => true, 'paymob_api_key' => 'key', 'paymob_integration_id' => '123',
            'paymob_iframe_id' => '456', 'paymob_hmac_secret' => 'hmac-secret',
        ]);
        Http::fake([
            'accept.paymob.com/api/auth/tokens' => Http::response(['token' => 'auth']),
            'accept.paymob.com/api/ecommerce/orders' => Http::response(['id' => 987]),
            'accept.paymob.com/api/acceptance/payment_keys' => Http::response(['token' => 'pk']),
        ]);

        $result = $this->checkout()->place($this->cartWith(2), $this->address('paymob'), null, (string) Str::uuid());
        $this->assertSame('https://accept.paymob.com/api/acceptance/iframes/456?payment_token=pk', $result['redirect']);
        $this->assertSame(3, $this->variant->fresh()->stock);

        $obj = [
            'id' => 555, 'amount_cents' => 25000, 'created_at' => '2026-12-20T10:00:00', 'currency' => 'EGP',
            'error_occured' => false, 'has_parent_transaction' => false, 'integration_id' => 123, 'is_3d_secure' => true,
            'is_auth' => false, 'is_capture' => false, 'is_refunded' => false, 'is_standalone_payment' => true,
            'is_voided' => false, 'order' => ['id' => 987], 'owner' => 1, 'pending' => false,
            'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'], 'success' => false,
        ];
        $gateway = app(PaymobGateway::class);
        $hmac = $gateway->computeHmac($obj, 'hmac-secret');

        $bad = Request::create('/webhooks/paymob?hmac=deadbeef', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['type' => 'TRANSACTION', 'obj' => $obj]));
        $this->expectExceptionOnce(fn () => $gateway->parseWebhook($bad, StoreSetting::current()), InvalidWebhookSignature::class);

        $good = Request::create("/webhooks/paymob?hmac={$hmac}", 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['type' => 'TRANSACTION', 'obj' => $obj]));
        app(PaymentService::class)->handleWebhook('paymob', $gateway->parseWebhook($good, StoreSetting::current()));

        $order = $result['order']->fresh();
        $this->assertSame(Order::STATUS_CANCELLED, $order->status);
        $this->assertSame(Payment::STATUS_FAILED, $order->latestPayment->status);
        $this->assertSame(5, $this->variant->fresh()->stock);
    }

    public function test_expired_payment_holds_are_cancelled_and_stock_returned(): void
    {
        StoreSetting::current()->update(['stripe_enabled' => true, 'stripe_secret_key' => 'sk_test_x', 'stripe_webhook_secret' => 'whsec_test']);
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_test_2', 'url' => 'https://checkout.stripe.com/x'])]);

        $order = $this->checkout()->place($this->cartWith(4), $this->address('stripe'), null, (string) Str::uuid())['order'];
        $this->assertSame(1, $this->variant->fresh()->stock);

        $this->travel(16)->minutes();
        $this->assertSame(1, app(PaymentService::class)->expireStaleOrders());

        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(5, $this->variant->fresh()->stock);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/checkout/sessions/cs_test_2/expire'));
    }

    public function test_guest_cart_merges_into_customer_cart_on_login(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $guest = $this->cartWith(2);
        $mine = Cart::create(['token' => (string) Str::uuid(), 'user_id' => $customer->id]);
        app(CartService::class)->add($mine, $this->variant->id, 1);

        app(CartService::class)->mergeGuestCart($guest->token, $customer);

        $this->assertSame(3, (int) $mine->items()->sum('quantity'));
        $this->assertDatabaseMissing('carts', ['id' => $guest->id]);
    }

    public function test_gateway_secrets_are_encrypted_and_never_serialized(): void
    {
        StoreSetting::current()->update(['stripe_secret_key' => 'sk_test_secret']);

        $raw = \DB::table('store_settings')->value('stripe_secret_key');
        $this->assertNotSame('sk_test_secret', $raw);
        $this->assertSame('sk_test_secret', StoreSetting::current()->stripe_secret_key);
        $this->assertArrayNotHasKey('stripe_secret_key', StoreSetting::current()->toArray());
    }

    private function checkout(): CheckoutService
    {
        return app(CheckoutService::class);
    }

    private function cartWith(int $quantity): Cart
    {
        $cart = Cart::create(['token' => (string) Str::uuid()]);
        app(CartService::class)->add($cart, $this->variant->id, $quantity);

        return $cart;
    }

    /** @return array<string, mixed> */
    private function address(string $method): array
    {
        return [
            'customer_name' => 'أحمد علي',
            'customer_phone' => '01000000000',
            'customer_email' => 'a@example.com',
            'shipping_zone_id' => ShippingZone::first()->id,
            'city' => 'مدينة نصر',
            'address_line' => '10 شارع عباس العقاد',
            'payment_method' => $method,
        ];
    }

    private function stripeRequest(string $payload, string $secret): Request
    {
        $t = time();
        $sig = hash_hmac('sha256', "{$t}.{$payload}", $secret);

        return Request::create('/webhooks/stripe', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$t},v1={$sig}",
        ], $payload);
    }

    private function expectExceptionOnce(callable $fn, string $class): void
    {
        try {
            $fn();
            $this->fail("Expected {$class}.");
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e);
        }
    }
}
