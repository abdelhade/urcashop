<?php

namespace Tests\Feature;

use App\Events\LowStockDetected;
use App\Events\PriceChanged;
use App\Events\StockUpdated;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class M1CatalogAndOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_subdomain_availability_rejects_reserved_and_accepts_valid_names(): void
    {
        $reserved = $this->getJson('http://localhost/register/check-subdomain?subdomain=admin');
        $reserved->assertOk()->assertJson(['available' => false]);

        $invalid = $this->getJson('http://localhost/register/check-subdomain?subdomain=ab');
        $invalid->assertOk()->assertJson(['available' => false]);

        $valid = $this->getJson('http://localhost/register/check-subdomain?subdomain=noor-shop');
        $valid->assertOk()->assertJson(['available' => true]);
    }

    public function test_inventory_service_logs_movements_and_dispatches_realtime_events(): void
    {
        Event::fake([StockUpdated::class, LowStockDetected::class, PriceChanged::class]);

        // Run tenant migrations in-memory to test tenant catalog & inventory domain logic
        $this->artisan('migrate', [
            '--path' => database_path('migrations/tenant'),
            '--realpath' => true,
        ]);

        $owner = User::factory()->create(['role' => 'owner']);

        $category = Category::create([
            'name' => 'إلكترونيات',
            'slug' => 'electronics',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'ساعة ذكية',
            'slug' => 'smart-watch',
            'status' => 'active',
            'track_inventory' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'title' => 'أسود',
            'sku' => 'WATCH-BLK',
            'price' => 1200,
            'stock' => 10,
            'low_stock_threshold' => 5,
            'is_default' => true,
        ]);

        $service = app(InventoryService::class);
        $updated = $service->setStock($variant, 3, 'manual_adjustment', $owner->id, 'اختبار خفض المخزون');

        $this->assertSame(3, $updated->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $variant->id,
            'quantity_change' => -7,
            'stock_after' => 3,
            'reason' => 'manual_adjustment',
        ]);

        Event::assertDispatched(StockUpdated::class, fn (StockUpdated $e) => $e->variantId === $variant->id && $e->available === 3);
        Event::assertDispatched(LowStockDetected::class, fn (LowStockDetected $e) => $e->variantId === $variant->id && $e->available === 3);
    }

    public function test_plan_limits_match_prd_configuration(): void
    {
        $this->assertTrue(Schema::hasTable('tenants'));

        $freeTenant = new Tenant(['id' => 't1', 'name' => 'Store 1', 'plan' => 'free']);
        $prepaidTenant = new Tenant(['id' => 't2', 'name' => 'Store 2', 'plan' => 'prepaid']);

        $this->assertSame(25, $freeTenant->maxProducts());
        $this->assertSame(25, $freeTenant->maxCompletedOrders());
        $this->assertSame(0.0, $freeTenant->effectiveOrderFee());
        $this->assertNull($prepaidTenant->maxProducts());
        $this->assertNull($prepaidTenant->maxCompletedOrders());
        $this->assertSame(2.0, $prepaidTenant->effectiveOrderFee());
    }
}
