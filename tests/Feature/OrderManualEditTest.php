<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientStockException;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use App\Models\StoreSetting;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\InventoryService;
use App\Services\OrderWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class OrderManualEditTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--path' => database_path('migrations/tenant'), '--realpath' => true]);

        $product = Product::create(['name' => 'قميص', 'slug' => 'shirt', 'status' => 'active', 'track_inventory' => true]);
        $this->variant = ProductVariant::create([
            'product_id' => $product->id,
            'title' => 'افتراضي',
            'sku' => 'SH-1',
            'price' => 100,
            'stock' => 10,
            'low_stock_threshold' => 1,
            'is_default' => true,
        ]);

        ShippingZone::create(['name' => 'القاهرة', 'rate' => 50, 'free_shipping_over' => 1000, 'is_active' => true]);
        StoreSetting::current()->update(['currency' => 'EGP', 'cod_enabled' => true]);
    }

    public function test_strict_mode_rejects_skipping_states_but_manual_mode_allows_any(): void
    {
        $order = $this->placeOrder(2);
        $workflow = app(OrderWorkflow::class);

        try {
            $workflow->transition($order, Order::STATUS_DELIVERED);
            $this->fail('Strict transition should be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
        }

        $workflow->transition($order, Order::STATUS_DELIVERED, null, null, manual: true);
        $this->assertSame(Order::STATUS_DELIVERED, $order->fresh()->status);
        $this->assertDatabaseHas('stock_reservations', ['order_id' => $order->id, 'status' => 'committed']);
    }

    public function test_cancel_returns_stock_and_reopen_takes_it_again_or_fails_when_unavailable(): void
    {
        $order = $this->placeOrder(3);
        $workflow = app(OrderWorkflow::class);
        $this->assertSame(7, $this->variant->fresh()->stock);

        $workflow->transition($order, Order::STATUS_CANCELLED);
        $this->assertSame(10, $this->variant->fresh()->stock);

        $workflow->transition($order, Order::STATUS_CONFIRMED, null, null, manual: true);
        $this->assertSame(7, $this->variant->fresh()->stock);
        $this->assertNull($order->fresh()->cancelled_at);

        $workflow->transition($order, Order::STATUS_CANCELLED);
        $this->variant->update(['stock' => 1]);

        try {
            $workflow->transition($order, Order::STATUS_CONFIRMED, null, null, manual: true);
            $this->fail('Reopening should fail without stock.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
            $this->assertSame(1, $this->variant->fresh()->stock);
        }
    }

    public function test_changing_a_line_quantity_moves_held_stock_by_the_difference(): void
    {
        $order = $this->placeOrder(2);
        $inventory = app(InventoryService::class);

        $inventory->adjustReservation($order, $this->variant->id, 5, 'edit');
        $this->assertSame(5, $this->variant->fresh()->stock);

        $inventory->adjustReservation($order, $this->variant->id, 1, 'edit');
        $this->assertSame(9, $this->variant->fresh()->stock);

        try {
            $inventory->adjustReservation($order, $this->variant->id, 50, 'edit');
            $this->fail('Should not exceed stock.');
        } catch (InsufficientStockException) {
            $this->assertSame(9, $this->variant->fresh()->stock);
        }

        $inventory->adjustReservation($order, $this->variant->id, 0, 'edit');
        $this->assertSame(10, $this->variant->fresh()->stock);
        $this->assertDatabaseHas('stock_reservations', ['order_id' => $order->id, 'status' => 'released']);
    }

    public function test_advance_moves_one_step_forward_and_never_into_refund(): void
    {
        $order = $this->placeOrder(1);
        $workflow = app(OrderWorkflow::class);

        foreach ([Order::STATUS_CONFIRMED, Order::STATUS_PROCESSING, Order::STATUS_SHIPPED, Order::STATUS_DELIVERED] as $expected) {
            $workflow->advance($order->fresh());
            $this->assertSame($expected, $order->fresh()->status);
        }

        $this->expectException(InvalidArgumentException::class);
        $workflow->advance($order->fresh());
    }

    public function test_invoicing_is_recorded_once_and_rejected_for_cancelled_orders(): void
    {
        $order = $this->placeOrder(1);
        $workflow = app(OrderWorkflow::class);

        $this->assertTrue($workflow->markInvoiced($order));
        $invoicedAt = $order->fresh()->invoiced_at;
        $this->assertNotNull($invoicedAt);
        $this->assertFalse($workflow->markInvoiced($order));
        $this->assertEquals($invoicedAt, $order->fresh()->invoiced_at);

        $cancelled = $this->placeOrder(1);
        $workflow->transition($cancelled, Order::STATUS_CANCELLED);
        $this->expectException(InvalidArgumentException::class);
        $workflow->markInvoiced($cancelled);
    }

    public function test_receiving_delivers_the_order_and_collects_cod_payment(): void
    {
        $order = $this->placeOrder(2);
        app(OrderWorkflow::class)->markReceived($order);

        $fresh = $order->fresh();
        $this->assertSame(Order::STATUS_DELIVERED, $fresh->status);
        $this->assertSame('paid', $fresh->payment_status);
        $this->assertNotNull($fresh->paid_at);
        $this->assertDatabaseHas('stock_reservations', ['order_id' => $order->id, 'status' => 'committed']);
    }

    private function placeOrder(int $quantity): Order
    {
        $cart = Cart::create(['token' => (string) Str::uuid()]);
        app(CartService::class)->add($cart, $this->variant->id, $quantity);

        return app(CheckoutService::class)->place($cart, [
            'customer_name' => 'أحمد علي',
            'customer_phone' => '01000000000',
            'customer_email' => 'a@example.com',
            'shipping_zone_id' => ShippingZone::first()->id,
            'city' => 'مدينة نصر',
            'address_line' => '10 شارع عباس العقاد',
            'payment_method' => 'cod',
        ], null, (string) Str::uuid())['order'];
    }
}
