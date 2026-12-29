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

    public function test_hero_background_defaults_to_solid_and_saves_a_gradient(): void
    {
        $this->assertSame('solid', StoreSetting::current()->storefront['home']['hero']['background']);

        $payload = $this->payload();
        $payload['home']['hero']['background'] = 'gradient';
        $payload['home']['hero']['gradient'] = ['from' => '#FF5500', 'to' => null, 'direction' => 'vertical'];
        $this->save($payload);

        $hero = StoreSetting::current()->fresh()->storefront['home']['hero'];
        $this->assertSame('gradient', $hero['background']);
        $this->assertSame(['from' => '#ff5500', 'to' => null, 'direction' => 'vertical'], $hero['gradient']);

        $bad = $this->payload();
        $bad['home']['hero']['background'] = 'video';
        $this->assertValidationFails($bad, 'home.hero.background');

        $badColor = $this->payload();
        $badColor['home']['hero']['gradient']['from'] = 'red';
        $this->assertValidationFails($badColor, 'home.hero.gradient.from');
    }

    public function test_stores_with_an_uploaded_banner_keep_showing_it_until_a_background_is_chosen(): void
    {
        $settings = StoreSetting::current();
        $settings->update(['banner_path' => 'banners/old.jpg']);

        $this->assertSame('image', $settings->fresh()->storefront['home']['hero']['background']);

        $settings->update(['storefront' => ['home' => ['hero' => ['background' => 'solid']]]]);
        $this->assertSame('solid', StoreSetting::current()->fresh()->storefront['home']['hero']['background']);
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
        $payload['design'] = ['font' => 'amiri', 'font_size' => 'lg', 'radius' => 'xl', 'density' => 'compact', 'button_style' => 'soft', 'button_shape' => 'pill'];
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

    public function test_motion_layout_cards_footer_and_extras_are_saved_and_validated(): void
    {
        $payload = $this->payload();
        $payload['motion'] = ['reveal' => 'rise', 'speed' => 'slow', 'card_hover' => 'glow', 'button_hover' => 'grow', 'hero' => 'zoom'];
        $payload['layout'] = ['width' => 'wide', 'columns' => 5, 'hero_height' => 'tall', 'hero_align' => 'center', 'section_title' => 'center'];
        $payload['cards'] = ['image_ratio' => 'portrait', 'style' => 'flat', 'show_category' => false, 'show_badges' => false, 'show_compare_price' => false];
        $payload['footer'] = ['style' => 'dark', 'text' => '  شحن لكل المحافظات  ', 'show_contact' => false];
        $payload['extras'] = ['whatsapp' => ['enabled' => true, 'number' => '+20 100-123 4567', 'message' => 'مرحبا'], 'scroll_top' => true];

        $this->save($payload);

        $saved = StoreSetting::current()->fresh()->storefront;
        $this->assertSame($payload['motion'], $saved['motion']);
        $this->assertSame(5, $saved['layout']['columns']);
        $this->assertSame('portrait', $saved['cards']['image_ratio']);
        $this->assertFalse($saved['cards']['show_badges']);
        $this->assertSame('شحن لكل المحافظات', $saved['footer']['text']);
        $this->assertSame('201001234567', $saved['extras']['whatsapp']['number']);
        $this->assertTrue($saved['extras']['scroll_top']);

        foreach ([
            ['motion', 'reveal', 'spin'],
            ['motion', 'card_hover', 'explode'],
            ['layout', 'columns', 7],
            ['layout', 'width', 'huge'],
            ['cards', 'image_ratio', 'circle'],
            ['footer', 'style', 'neon'],
        ] as [$group, $field, $value]) {
            $bad = $this->payload();
            $bad[$group][$field] = $value;
            $this->assertValidationFails($bad, "{$group}.{$field}");
        }

        $noNumber = $this->payload();
        $noNumber['extras']['whatsapp'] = ['enabled' => true, 'number' => '', 'message' => ''];
        $this->assertValidationFails($noNumber, 'extras.whatsapp.number');

        $badNumber = $this->payload();
        $badNumber['extras']['whatsapp'] = ['enabled' => false, 'number' => 'call me', 'message' => ''];
        $this->assertValidationFails($badNumber, 'extras.whatsapp.number');
    }

    public function test_product_page_options_are_saved_and_validated(): void
    {
        $payload = $this->payload();
        $payload['product_page'] = [
            'thumbs' => 'side', 'gallery_side' => 'end', 'image_ratio' => 'portrait', 'zoom' => 'lightbox',
            'sticky_gallery' => true, 'show_breadcrumb' => false, 'show_category' => false, 'show_sku' => false,
            'show_stock' => false, 'show_share' => true, 'show_trust' => true, 'show_buy_now' => true, 'sticky_bar' => true,
            'enter' => 'rise', 'image_change' => 'slide', 'cart_feedback' => 'fly', 'price_flash' => true,
        ];

        $this->save($payload);

        $this->assertSame($payload['product_page'], StoreSetting::current()->fresh()->storefront['product_page']);

        foreach ([
            ['thumbs', 'left'],
            ['gallery_side', 'top'],
            ['image_ratio', 'circle'],
            ['zoom', 'magnify'],
            ['enter', 'spin'],
            ['image_change', 'flip'],
            ['cart_feedback', 'confetti'],
        ] as [$field, $value]) {
            $bad = $this->payload();
            $bad['product_page'][$field] = $value;
            $this->assertValidationFails($bad, "product_page.{$field}");
        }
    }

    public function test_carousel_slides_are_uploaded_edited_reordered_and_removed(): void
    {
        Storage::fake('public');
        $controller = app(StorefrontSettingsController::class);

        $controller->addSlide($this->fileRequest(UploadedFile::fake()->image('a.jpg', 1600, 600)));
        $controller->addSlide($this->fileRequest(UploadedFile::fake()->image('b.png', 1600, 600)));

        $slides = StoreSetting::current()->fresh()->storefront['home']['carousel']['slides'];
        $this->assertCount(2, $slides);
        $this->assertNotNull($slides[0]['image_url']);
        Storage::disk('public')->assertExists($slides[0]['image']);

        // Reorder, edit text, and try to smuggle in a foreign image path and an unknown slide.
        $payload = $this->payload();
        $payload['home']['carousel'] = [
            'enabled' => true, 'autoplay' => true, 'interval' => 8, 'arrows' => true, 'dots' => false, 'height' => 'tall',
            'transition' => 'slide', 'speed' => 'slow', 'loop' => false, 'pause_on_hover' => false,
            'text_position' => 'center', 'text_align' => 'center', 'shade' => 50, 'radius' => 'xl',
            'arrow_style' => 'minimal', 'dot_style' => 'numbers',
            'slides' => [
                ['id' => $slides[1]['id'], 'image' => 'evil/path.png', 'title' => 'الثانية', 'subtitle' => '', 'button' => 'تسوق', 'link' => '/?category=x'],
                ['id' => 'does-not-exist', 'title' => 'x', 'subtitle' => '', 'button' => '', 'link' => ''],
                ['id' => $slides[0]['id'], 'title' => 'الأولى', 'subtitle' => 'وصف', 'button' => '', 'link' => 'https://example.com'],
            ],
        ];
        $this->save($payload);

        $saved = StoreSetting::current()->fresh()->storefront['home']['carousel'];
        $this->assertSame(8, $saved['interval']);
        $this->assertSame('tall', $saved['height']);
        $this->assertSame(['slide', 'slow', false, false], [$saved['transition'], $saved['speed'], $saved['loop'], $saved['pause_on_hover']]);
        $this->assertSame(['center', 'center', 50, 'xl', 'minimal', 'numbers'], [$saved['text_position'], $saved['text_align'], $saved['shade'], $saved['radius'], $saved['arrow_style'], $saved['dot_style']]);
        $this->assertSame([$slides[1]['id'], $slides[0]['id']], array_column($saved['slides'], 'id'));
        $this->assertSame($slides[1]['image'], $saved['slides'][0]['image']);
        $this->assertSame('الثانية', $saved['slides'][0]['title']);

        $bad = $payload;
        $bad['home']['carousel']['slides'][0]['link'] = 'javascript:alert(1)';
        $this->assertValidationFails($bad, 'home.carousel.slides.0.link');

        // Omitting a slide from the form deletes it and its file; removeSlide does the same on demand.
        $payload['home']['carousel']['slides'] = [$payload['home']['carousel']['slides'][0]];
        $this->save($payload);
        Storage::disk('public')->assertMissing($slides[0]['image']);

        $controller->removeSlide($slides[1]['id']);
        Storage::disk('public')->assertMissing($slides[1]['image']);
        $this->assertSame([], StoreSetting::current()->fresh()->storefront['home']['carousel']['slides']);

        $enabledEmpty = $this->payload();
        $enabledEmpty['home']['carousel']['enabled'] = true;
        $this->assertValidationFails($enabledEmpty, 'home.carousel.slides');
    }

    public function test_carousel_options_are_validated(): void
    {
        foreach ([
            ['transition', 'flip'], ['speed', 'warp'], ['text_position', 'left'], ['text_align', 'end'],
            ['shade', 95], ['shade', -1], ['radius', 'round'], ['arrow_style', 'star'], ['dot_style', 'bars'],
        ] as [$key, $value]) {
            $payload = $this->payload();
            $payload['home']['carousel'][$key] = $value;
            $this->assertValidationFails($payload, "home.carousel.{$key}");
        }
    }

    public function test_slides_have_a_mobile_image_a_switch_and_a_schedule(): void
    {
        Storage::fake('public');
        $controller = app(StorefrontSettingsController::class);
        $controller->addSlide($this->fileRequest(UploadedFile::fake()->image('a.jpg', 1600, 600)));

        $slide = StoreSetting::current()->fresh()->storefront['home']['carousel']['slides'][0];
        $this->assertTrue($slide['enabled']);
        $this->assertNull($slide['mobile_image_url']);

        $controller->setSlideMobileImage($this->fileRequest(UploadedFile::fake()->image('m.jpg', 600, 900)), $slide['id']);
        $withMobile = StoreSetting::current()->fresh()->storefront['home']['carousel']['slides'][0];
        $this->assertNotNull($withMobile['mobile_image_url']);
        Storage::disk('public')->assertExists($withMobile['mobile_image']);

        $payload = $this->payload();
        $payload['home']['carousel']['enabled'] = true;
        $payload['home']['carousel']['slides'] = [[
            'id' => $slide['id'], 'title' => 'عرض', 'subtitle' => '', 'button' => '', 'link' => '',
            'enabled' => false, 'starts_at' => '2026-12-01', 'ends_at' => '2026-12-31',
        ]];
        $this->save($payload);

        $saved = StoreSetting::current()->fresh()->storefront['home']['carousel']['slides'][0];
        $this->assertFalse($saved['enabled']);
        $this->assertSame(['2026-12-01', '2026-12-31'], [$saved['starts_at'], $saved['ends_at']]);
        $this->assertSame($withMobile['mobile_image'], $saved['mobile_image']);

        $backwards = $payload;
        $backwards['home']['carousel']['slides'][0]['starts_at'] = '2026-12-31';
        $backwards['home']['carousel']['slides'][0]['ends_at'] = '2026-12-01';
        $this->assertValidationFails($backwards, 'home.carousel.slides.0.ends_at');

        $controller->removeSlideMobileImage($slide['id']);
        Storage::disk('public')->assertMissing($withMobile['mobile_image']);
        $this->assertNull(StoreSetting::current()->fresh()->storefront['home']['carousel']['slides'][0]['mobile_image']);

        $controller->removeSlide($slide['id']);
        $this->assertSame([], StoreSetting::current()->fresh()->storefront['home']['carousel']['slides']);
    }

    public function test_only_live_slides_reach_visitors(): void
    {
        $slides = [
            ['id' => 'on', 'enabled' => true, 'starts_at' => null, 'ends_at' => null],
            ['id' => 'off', 'enabled' => false, 'starts_at' => null, 'ends_at' => null],
            ['id' => 'future', 'enabled' => true, 'starts_at' => '2026-12-25', 'ends_at' => null],
            ['id' => 'past', 'enabled' => true, 'starts_at' => null, 'ends_at' => '2026-12-23'],
            ['id' => 'today', 'enabled' => true, 'starts_at' => '2026-12-24', 'ends_at' => '2026-12-24'],
            ['id' => 'legacy'],
        ];

        $live = StorefrontConfig::liveSlides($slides, '2026-12-24');

        $this->assertSame(['on', 'today', 'legacy'], array_column($live, 'id'));

        // The storefront controller swaps the filtered list onto the model before rendering.
        $settings = StoreSetting::current();
        $config = $settings->storefront;
        $config['home']['carousel']['slides'] = StorefrontConfig::liveSlides($slides, '2026-12-24');
        $settings->storefront = $config;

        $this->assertSame(['on', 'today', 'legacy'], array_column($settings->storefront['home']['carousel']['slides'], 'id'));
        $this->assertSame(['on', 'today', 'legacy'], array_column($settings->toArray()['storefront']['home']['carousel']['slides'], 'id'));
    }

    public function test_images_up_to_eight_megabytes_are_accepted(): void
    {
        Storage::fake('public');
        $controller = app(StorefrontSettingsController::class);

        $controller->uploadMedia($this->fileRequest(UploadedFile::fake()->image('big.jpg', 800, 600)->size(8000)), 'banner');
        $this->assertNotNull(StoreSetting::current()->fresh()->banner_path);

        try {
            $controller->uploadMedia($this->fileRequest(UploadedFile::fake()->image('huge.jpg', 800, 600)->size(8500)), 'banner');
            $this->fail('Expected a validation error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }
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
            'motion' => $defaults['motion'],
            'layout' => $defaults['layout'],
            'cards' => $defaults['cards'],
            'footer' => $defaults['footer'],
            'extras' => $defaults['extras'],
            'home' => $defaults['home'],
            'product' => $defaults['product'],
            'product_page' => $defaults['product_page'],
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
