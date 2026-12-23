<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Integrations\IntegrationException;
use App\Services\Integrations\UrcaClient;
use App\Services\Integrations\UrcaSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UrcaSyncTest extends TestCase
{
    use RefreshDatabase;

    private const CONFIG = ['url' => 'https://demo.urca.test', 'username' => 'admin@demo.test', 'password' => 'secret', 'store_id' => 7];

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--path' => database_path('migrations/tenant'), '--realpath' => true]);
        Event::fake();
    }

    public function test_existing_codes_get_price_and_stock_but_keep_shop_name_and_new_codes_are_created(): void
    {
        $existing = $this->product('اسم المتجر', 'A1', price: 10, stock: 5);

        $this->fakeErp([
            ['id' => 1, 'code' => 'A1', 'name' => 'اسم يوركا', 'price' => 15.5, 'qty' => 7.6, 'image' => null],
            ['id' => 2, 'code' => 'B2', 'name' => 'صنف جديد', 'description' => 'وصف', 'price' => 20, 'qty' => 3, 'image' => 'https://demo.urca.test/tenant-media/b2.jpg'],
            ['id' => 3, 'code' => '', 'name' => 'بدون كود', 'price' => 1, 'qty' => 1],
            ['id' => 4, 'code' => 'C3', 'name' => 'رصيد سالب', 'price' => 5, 'qty' => -2],
        ]);

        $summary = app(UrcaSyncService::class)->sync(self::CONFIG);

        $this->assertSame(['total' => 4, 'created' => 2, 'updated' => 1, 'unchanged' => 0, 'skipped_no_code' => 1, 'skipped_limit' => 0], $summary);

        $existing->refresh();
        $variant = $existing->variants()->first();
        $this->assertSame('اسم المتجر', $existing->name);
        $this->assertSame('15.50', $variant->price);
        $this->assertSame(7, $variant->stock);
        $this->assertSame('urca', $variant->external_source);
        $this->assertSame('A1', $variant->external_code);

        $created = ProductVariant::query()->where('sku', 'B2')->firstOrFail()->product;
        $this->assertSame('صنف جديد', $created->name);
        $this->assertSame('active', $created->status);
        $this->assertSame('وصف', $created->description);
        $this->assertSame(3, $created->variants()->first()->stock);
        $this->assertSame('https://demo.urca.test/tenant-media/b2.jpg', $created->images()->first()->path);

        $this->assertSame(0, ProductVariant::query()->where('sku', 'C3')->firstOrFail()->stock);

        Http::assertSent(fn ($request) => $request->url() === 'https://demo.urca.test/api/commerce-app/logout');
    }

    public function test_link_survives_sku_edits_and_unchanged_items_are_reported(): void
    {
        $this->fakeErp([['id' => 1, 'code' => 'A1', 'name' => 'يوركا', 'price' => 10, 'qty' => 5]]);
        app(UrcaSyncService::class)->sync(self::CONFIG);

        ProductVariant::query()->where('sku', 'A1')->update(['sku' => 'MY-SKU']);
        Product::query()->update(['name' => 'اسم عدلته']);

        $summary = app(UrcaSyncService::class)->sync(self::CONFIG);

        $this->assertSame(1, $summary['unchanged']);
        $this->assertSame(1, Product::query()->count());
        $this->assertSame('اسم عدلته', Product::query()->first()->name);
    }

    public function test_pages_are_followed_until_the_erp_says_done(): void
    {
        Http::fake([
            '*/api/commerce-app/login' => Http::response(['success' => true, 'token' => 't', 'stores' => []]),
            '*/api/commerce-app/products*' => Http::sequence()
                ->push(['success' => true, 'data' => [['id' => 1, 'code' => 'P1', 'name' => 'أ', 'price' => 1, 'qty' => 1]], 'next_after_id' => 1])
                ->push(['success' => true, 'data' => [['id' => 2, 'code' => 'P2', 'name' => 'ب', 'price' => 1, 'qty' => 1]], 'next_after_id' => null]),
            '*/api/commerce-app/logout' => Http::response(['success' => true]),
        ]);

        $summary = app(UrcaSyncService::class)->sync(self::CONFIG);

        $this->assertSame(2, $summary['created']);
    }

    public function test_erp_error_messages_reach_the_merchant(): void
    {
        Http::fake(['*/api/commerce-app/login' => Http::response(['success' => false, 'message' => 'اسم المستخدم أو كلمة المرور غير صحيحة.'], 422)]);

        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('اسم المستخدم أو كلمة المرور غير صحيحة.');

        app(UrcaSyncService::class)->sync(self::CONFIG);
    }

    public function test_url_is_reduced_to_the_company_host(): void
    {
        $this->assertSame('https://demo.urca.app', UrcaClient::normalizeUrl(' demo.urca.app/admin/dashboard/ '));
        $this->assertSame('http://demo.localhost:8000', UrcaClient::normalizeUrl('http://demo.localhost:8000/login'));
    }

    /** @param list<array<string, mixed>> $items */
    private function fakeErp(array $items): void
    {
        Http::fake([
            '*/api/commerce-app/login' => Http::response(['success' => true, 'token' => 'tok', 'stores' => [['id' => 7, 'name' => 'الرئيسي']]]),
            '*/api/commerce-app/products*' => Http::response(['success' => true, 'data' => $items, 'next_after_id' => null]),
            '*/api/commerce-app/logout' => Http::response(['success' => true]),
        ]);
    }

    private function product(string $name, string $sku, float $price, int $stock): Product
    {
        $product = Product::create(['name' => $name, 'slug' => Product::uniqueSlug(null, $sku), 'status' => 'active']);
        ProductVariant::create(['product_id' => $product->id, 'sku' => $sku, 'price' => $price, 'stock' => $stock, 'is_default' => true]);

        return $product;
    }
}
