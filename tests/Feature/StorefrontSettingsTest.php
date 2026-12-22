<?php

namespace Tests\Feature;

use App\Http\Controllers\Tenant\StorefrontSettingsController;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use App\Models\StoreSetting;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\StorefrontCatalog;
use App\Support\StorefrontConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StorefrontSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--path' => database_path('migrations/tenant'), '--realpath' => true]);
        ShippingZone::create(['name' => 'القاهرة', 'rate' => 50, 'free_shipping_over' => 100000, 'is_active' => true]);
        StoreSetting::current()->update(['currency' => 'EGP', 'cod_enabled' => true]);
    }

    public function test_missing_or_partial_settings_fall_back_to_defaults_and_unknown_keys_are_dropped(): void
    {
        $settings = StoreSetting::current();
        $this->assertSame('radius', $settings->storefront['theme']);
        $this->assertSame('both', $settings->storefront['color_mode']);
        $this->assertTrue($settings->storefront['product']['recommended']['enabled']);

        $settings->update(['storefront' => ['theme' => 'glass', 'home' => ['hero' => ['enabled' => false]], 'rogue' => 'x']]);
        $fresh = StoreSetting::current()->fresh();

        $this->assertSame('glass', $fresh->storefront['theme']);
        $this->assertFalse($fresh->storefront['home']['hero']['enabled']);
        $this->assertSame('', $fresh->storefront['home']['hero']['title']);
        $this->assertArrayNotHasKey('rogue', $fresh->storefront);

        // What the browser receives (Inertia serializes the model) must carry the saved values, not the defaults.
        $serialized = $fresh->toArray()['storefront'];
        $this->assertSame('glass', $serialized['theme']);
        $this->assertFalse($serialized['home']['hero']['enabled']);
        $this->assertSame('glass', json_decode($fresh->toJson(), true)['storefront']['theme']);
    }

    public function test_settings_page_saves_a_validated_and_normalized_tree(): void
    {
        $payload = $this->payload(['theme' => 'brutal', 'color_mode' => 'dark', 'primary_color' => '#FF5500']);
        $payload['colors']['dark']['background'] = '#101010';
        $payload['home']['sections']['best_sellers'] = ['enabled' => true, 'limit' => 8];
        $payload['product']['most_visited'] = ['enabled' => true, 'limit' => 3];

        $this->save($payload);

        $settings = StoreSetting::current()->fresh();
        $this->assertSame('#ff5500', $settings->primary_color);
        $this->assertSame('brutal', $settings->storefront['theme']);
        $this->assertSame('dark', $settings->storefront['color_mode']);
        $this->assertSame('#101010', $settings->storefront['colors']['dark']['background']);
        $this->assertNull($settings->storefront['colors']['light']['background']);
        $this->assertSame(['enabled' => true, 'limit' => 8], $settings->storefront['home']['sections']['best_sellers']);
        $this->assertSame(['enabled' => true, 'limit' => 3], $settings->storefront['product']['most_visited']);
    }

    public function test_settings_page_rejects_unknown_themes_bad_colors_and_an_empty_storefront(): void
    {
        foreach ([
            ['theme' => 'neon'],
            ['color_mode' => 'auto'],
            ['primary_color' => 'red'],
        ] as $override) {
            try {
                $this->save($this->payload($override));
                $this->fail('Expected a validation error for '.json_encode($override));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey(array_key_first($override), $e->errors());
            }
        }

        $badColor = $this->payload();
        $badColor['colors']['light']['text'] = 'javascript:alert(1)';
        $this->assertValidationFails($badColor, 'colors.light.text');

        $badLimit = $this->payload();
        $badLimit['home']['sections']['on_sale']['limit'] = 99;
        $this->assertValidationFails($badLimit, 'home.sections.on_sale.limit');

        $empty = $this->payload();
        $empty['home']['all_products']['enabled'] = false;
        $this->assertValidationFails($empty, 'home.all_products.enabled');
    }

    public function test_design_header_and_new_themes_are_saved_and_validated(): void
    {
        $payload = $this->payload(['theme' => 'luxe']);
        $payload['design'] = ['font' => 'amiri', 'font_size' => 'lg', 'radius' => 'xl', 'density' => 'compact', 'button_style' => 'gradient', 'button_shape' => 'pill'];
        $payload['header'] = ['sticky' => false, 'style' => 'primary', 'show_name' => false, 'show_tagline' => false, 'show_search' => false];
        $payload['home']['hero']['overlay'] = false;

        $this->save($payload);

        $saved = StoreSetting::current()->fresh()->storefront;
        $this->assertSame('luxe', $saved['theme']);
        $this->assertSame($payload['design'], $saved['design']);
        $this->assertSame($payload['header'], $saved['header']);
        $this->assertFalse($saved['home']['hero']['overlay']);

        foreach ([
            ['design', 'font', 'comic'],
            ['design', 'font_size', 'huge'],
            ['design', 'radius', 'round'],
            ['design', 'density', 'tight'],
            ['design', 'button_style', 'neon'],
            ['design', 'button_shape', 'star'],
            ['header', 'style', 'rainbow'],
        ] as [$group, $field, $value]) {
            $bad = $this->payload();
            $bad[$group][$field] = $value;
            $this->assertValidationFails($bad, "{$group}.{$field}");
        }
    }

    public function test_logo_and_banner_can_be_uploaded_replaced_and_removed(): void
    {
        Storage::fake('public');
        $controller = app(StorefrontSettingsController::class);

        $controller->uploadMedia($this->fileRequest(UploadedFile::fake()->image('logo.png', 200, 200)), 'logo');
        $first = StoreSetting::current()->fresh()->logo_path;
        $this->assertNotEmpty($first);
        Storage::disk('public')->assertExists($first);
        $this->assertNotNull(StoreSetting::current()->fresh()->toArray()['logo_url']);

        $controller->uploadMedia($this->fileRequest(UploadedFile::fake()->image('logo2.jpg', 200, 200)), 'logo');
        Storage::disk('public')->assertMissing($first);

        $controller->uploadMedia($this->fileRequest(UploadedFile::fake()->image('banner.webp', 1600, 600)), 'banner');
        $banner = StoreSetting::current()->fresh()->banner_path;
        Storage::disk('public')->assertExists($banner);
        $this->assertNotNull(StoreSetting::current()->fresh()->toArray()['banner_url']);

        $controller->removeMedia('banner');
        Storage::disk('public')->assertMissing($banner);
        $this->assertNull(StoreSetting::current()->fresh()->banner_path);
        $this->assertNull(StoreSetting::current()->fresh()->toArray()['banner_url']);
    }

    public function test_media_upload_rejects_non_images(): void
    {
        Storage::fake('public');

        try {
            app(StorefrontSettingsController::class)->uploadMedia($this->fileRequest(UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')), 'logo');
            $this->fail('Expected a validation error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }
    }

    public function test_best_sellers_rank_by_units_and_ignore_cancelled_orders(): void
    {
        $a = $this->product('a', 'A', 100);
        $b = $this->product('b', 'B', 100);
        $c = $this->product('c', 'C', 100);

        $this->placeOrder($a, 1);
        $this->placeOrder($b, 3);
        $cancelled = $this->placeOrder($c, 9);
        $cancelled->update(['status' => Order::STATUS_CANCELLED]);

        $ranked = app(StorefrontCatalog::class)->bestSellers(4)->pluck('slug')->all();

        $this->assertSame(['b', 'a'], $ranked);
    }

    public function test_visits_count_once_per_session_and_feed_most_visited(): void
    {
        $a = $this->product('a', 'A', 100);
        $b = $this->product('b', 'B', 100);
        $catalog = app(StorefrontCatalog::class);

        $request = $this->guestRequest();
        $catalog->recordVisit($request, $a);
        $catalog->recordVisit($request, $a);
        $catalog->recordVisit($request, $b);
        $catalog->recordVisit($this->guestRequest(), $b);

        $this->assertSame(1, (int) $a->fresh()->views_count);
        $this->assertSame(2, (int) $b->fresh()->views_count);
        $this->assertSame(['b', 'a'], $catalog->mostVisited(4)->pluck('slug')->all());
        $this->assertSame(['a'], $catalog->mostVisited(4, $b->id)->pluck('slug')->all());
    }

    public function test_on_sale_new_and_recommended_lists(): void
    {
        $plain = $this->product('plain', 'Plain', 100);
        $sale = $this->product('sale', 'Sale', 80);
        $sale->variants()->update(['compare_at_price' => 120]);
        $draft = $this->product('draft', 'Draft', 100);
        $draft->update(['status' => 'draft']);
        $catalog = app(StorefrontCatalog::class);

        $this->assertSame(['sale'], $catalog->onSale(4)->pluck('slug')->all());
        $this->assertSame(['sale', 'plain'], $catalog->newArrivals(4)->pluck('slug')->all());
        $this->assertSame(['plain'], $catalog->newArrivals(4, $sale->id)->pluck('slug')->all());
        $this->assertSame(['sale'], $catalog->recommendedFor($plain, 4)->pluck('slug')->all());
    }

    public function test_defaults_keep_the_original_storefront_behaviour(): void
    {
        $config = StorefrontConfig::defaults();

        $this->assertTrue($config['home']['all_products']['enabled']);
        $this->assertTrue($config['product']['recommended']['enabled']);
        foreach (StorefrontConfig::HOME_SECTIONS as $key) {
            $this->assertFalse($config['home']['sections'][$key]['enabled']);
        }
    }

    /** @param array<string, mixed> $override */
    private function payload(array $override = []): array
    {
        $defaults = StorefrontConfig::defaults();

        return $override + [
            'primary_color' => '#00aeef',
            'theme' => $defaults['theme'],
            'color_mode' => $defaults['color_mode'],
            'colors' => $defaults['colors'],
            'design' => $defaults['design'],
            'header' => $defaults['header'],
            'home' => $defaults['home'],
            'product' => $defaults['product'],
        ];
    }

    /** @param array<string, mixed> $payload */
    private function save(array $payload): void
    {
        app(StorefrontSettingsController::class)->update(Request::create('/dashboard/storefront', 'PUT', $payload));
    }

    /** @param array<string, mixed> $payload */
    private function assertValidationFails(array $payload, string $key): void
    {
        try {
            $this->save($payload);
            $this->fail("Expected a validation error on {$key}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    private function fileRequest(UploadedFile $file): Request
    {
        return Request::create('/dashboard/storefront/media', 'POST', [], [], ['file' => $file]);
    }

    private function guestRequest(): Request
    {
        $request = Request::create('/products/x');
        $request->setLaravelSession(new Store('test', new ArraySessionHandler(10)));

        return $request;
    }

    private function product(string $slug, string $name, int $price): Product
    {
        $product = Product::create(['name' => $name, 'slug' => $slug, 'status' => 'active', 'track_inventory' => true]);
        ProductVariant::create([
            'product_id' => $product->id,
            'title' => 'افتراضي',
            'sku' => strtoupper($slug),
            'price' => $price,
            'stock' => 50,
            'low_stock_threshold' => 1,
            'is_default' => true,
        ]);

        return $product;
    }

    private function placeOrder(Product $product, int $quantity): Order
    {
        $cart = Cart::create(['token' => (string) Str::uuid()]);
        app(CartService::class)->add($cart, $product->variants()->first()->id, $quantity);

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
