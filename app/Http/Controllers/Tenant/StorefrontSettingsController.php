<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use App\Support\StorefrontConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** Appearance of the public storefront: theme, colors, typography, header, media and which sections to show. */
class StorefrontSettingsController extends Controller
{
    /** Uploadable images: kind => [store_settings column, max size in KB]. */
    private const MEDIA = [
        'logo' => ['column' => 'logo_path', 'max' => 8192, 'label' => 'الشعار'],
        'banner' => ['column' => 'banner_path', 'max' => 8192, 'label' => 'صورة البانر'],
    ];

    private const IMAGE_RULES = ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,avif', 'max:8192'];

    private const IMAGE_MESSAGES = [
        'file.mimes' => 'الصيغ المسموحة: JPG وPNG وWEBP وGIF وAVIF.',
        'file.max' => 'الحد الأقصى لحجم الصورة 8 ميجابايت.',
    ];

    public function edit(): InertiaResponse
    {
        $settings = StoreSetting::current();

        return Inertia::render('Tenant/Dashboard/Storefront/Index', [
            'settings' => [
                'primary_color' => $settings->primary_color ?: '#00aeef',
                'storefront' => $settings->storefront,
            ],
            'media' => [
                'logo' => $settings->logo_url,
                'banner' => $settings->banner_url,
            ],
            'themes' => StorefrontConfig::THEMES,
            'colorModes' => StorefrontConfig::COLOR_MODES,
            'fonts' => StorefrontConfig::FONTS,
            'fontSizes' => StorefrontConfig::FONT_SIZES,
            'radii' => StorefrontConfig::RADII,
            'densities' => StorefrontConfig::DENSITIES,
            'buttonStyles' => StorefrontConfig::BUTTON_STYLES,
            'buttonShapes' => StorefrontConfig::BUTTON_SHAPES,
            'headerStyles' => StorefrontConfig::HEADER_STYLES,
            'options' => [
                'reveals' => StorefrontConfig::REVEALS,
                'speeds' => StorefrontConfig::SPEEDS,
                'cardHovers' => StorefrontConfig::CARD_HOVERS,
                'buttonHovers' => StorefrontConfig::BUTTON_HOVERS,
                'heroMotions' => StorefrontConfig::HERO_MOTIONS,
                'widths' => StorefrontConfig::WIDTHS,
                'columns' => StorefrontConfig::COLUMNS,
                'heroHeights' => StorefrontConfig::HERO_HEIGHTS,
                'heroAligns' => StorefrontConfig::HERO_ALIGNS,
                'carouselTransitions' => StorefrontConfig::CAROUSEL_TRANSITIONS,
                'carouselTextPositions' => StorefrontConfig::CAROUSEL_TEXT_POSITIONS,
                'carouselRadii' => StorefrontConfig::CAROUSEL_RADII,
                'carouselArrowStyles' => StorefrontConfig::CAROUSEL_ARROW_STYLES,
                'carouselDotStyles' => StorefrontConfig::CAROUSEL_DOT_STYLES,
                'carouselMaxShade' => StorefrontConfig::CAROUSEL_MAX_SHADE,
                'heroBackgrounds' => StorefrontConfig::HERO_BACKGROUNDS,
                'gradientDirections' => StorefrontConfig::GRADIENT_DIRECTIONS,
                'titleStyles' => StorefrontConfig::TITLE_STYLES,
                'imageRatios' => StorefrontConfig::IMAGE_RATIOS,
                'cardStyles' => StorefrontConfig::CARD_STYLES,
                'footerStyles' => StorefrontConfig::FOOTER_STYLES,
                'thumbs' => StorefrontConfig::THUMBS,
                'gallerySides' => StorefrontConfig::GALLERY_SIDES,
                'zooms' => StorefrontConfig::ZOOMS,
                'imageChanges' => StorefrontConfig::IMAGE_CHANGES,
                'cartFeedbacks' => StorefrontConfig::CART_FEEDBACKS,
                'carouselIntervals' => StorefrontConfig::CAROUSEL_INTERVALS,
                'maxSlides' => StorefrontConfig::MAX_SLIDES,
            ],
            'limits' => StorefrontConfig::LIMITS,
            'perPage' => StorefrontConfig::PER_PAGE,
            'defaults' => StorefrontConfig::defaults(),
            'storeName' => $settings->store_name,
            'tagline' => $settings->tagline,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $hex = ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $section = fn (string $prefix) => [
            "{$prefix}.enabled" => ['required', 'boolean'],
            "{$prefix}.limit" => ['required', 'integer', Rule::in(StorefrontConfig::LIMITS)],
        ];

        $rules = [
            'primary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme' => ['required', Rule::in(array_keys(StorefrontConfig::THEMES))],
            'color_mode' => ['required', Rule::in(array_keys(StorefrontConfig::COLOR_MODES))],
            'colors.accent' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'design.font' => ['required', Rule::in(array_keys(StorefrontConfig::FONTS))],
            'design.font_size' => ['required', Rule::in(array_keys(StorefrontConfig::FONT_SIZES))],
            'design.radius' => ['required', Rule::in(array_keys(StorefrontConfig::RADII))],
            'design.density' => ['required', Rule::in(array_keys(StorefrontConfig::DENSITIES))],
            'design.button_style' => ['required', Rule::in(array_keys(StorefrontConfig::BUTTON_STYLES))],
            'design.button_shape' => ['required', Rule::in(array_keys(StorefrontConfig::BUTTON_SHAPES))],
            'header.sticky' => ['required', 'boolean'],
            'header.style' => ['required', Rule::in(array_keys(StorefrontConfig::HEADER_STYLES))],
            'header.show_name' => ['required', 'boolean'],
            'header.show_tagline' => ['required', 'boolean'],
            'header.show_search' => ['required', 'boolean'],
            'motion.reveal' => ['required', Rule::in(array_keys(StorefrontConfig::REVEALS))],
            'motion.speed' => ['required', Rule::in(array_keys(StorefrontConfig::SPEEDS))],
            'motion.card_hover' => ['required', Rule::in(array_keys(StorefrontConfig::CARD_HOVERS))],
            'motion.button_hover' => ['required', Rule::in(array_keys(StorefrontConfig::BUTTON_HOVERS))],
            'motion.hero' => ['required', Rule::in(array_keys(StorefrontConfig::HERO_MOTIONS))],
            'layout.width' => ['required', Rule::in(array_keys(StorefrontConfig::WIDTHS))],
            'layout.columns' => ['required', 'integer', Rule::in(StorefrontConfig::COLUMNS)],
            'layout.hero_height' => ['required', Rule::in(array_keys(StorefrontConfig::HERO_HEIGHTS))],
            'layout.hero_align' => ['required', Rule::in(array_keys(StorefrontConfig::HERO_ALIGNS))],
            'layout.section_title' => ['required', Rule::in(array_keys(StorefrontConfig::TITLE_STYLES))],
            'cards.image_ratio' => ['required', Rule::in(array_keys(StorefrontConfig::IMAGE_RATIOS))],
            'cards.style' => ['required', Rule::in(array_keys(StorefrontConfig::CARD_STYLES))],
            'cards.show_category' => ['required', 'boolean'],
            'cards.show_badges' => ['required', 'boolean'],
            'cards.show_compare_price' => ['required', 'boolean'],
            'product_page.thumbs' => ['required', Rule::in(array_keys(StorefrontConfig::THUMBS))],
            'product_page.gallery_side' => ['required', Rule::in(array_keys(StorefrontConfig::GALLERY_SIDES))],
            'product_page.image_ratio' => ['required', Rule::in(array_keys(StorefrontConfig::IMAGE_RATIOS))],
            'product_page.zoom' => ['required', Rule::in(array_keys(StorefrontConfig::ZOOMS))],
            'product_page.enter' => ['required', Rule::in(array_keys(StorefrontConfig::REVEALS))],
            'product_page.image_change' => ['required', Rule::in(array_keys(StorefrontConfig::IMAGE_CHANGES))],
            'product_page.cart_feedback' => ['required', Rule::in(array_keys(StorefrontConfig::CART_FEEDBACKS))],
            'product_page.sticky_gallery' => ['required', 'boolean'],
            'product_page.show_breadcrumb' => ['required', 'boolean'],
            'product_page.show_category' => ['required', 'boolean'],
            'product_page.show_sku' => ['required', 'boolean'],
            'product_page.show_stock' => ['required', 'boolean'],
            'product_page.show_share' => ['required', 'boolean'],
            'product_page.show_trust' => ['required', 'boolean'],
            'product_page.show_buy_now' => ['sometimes', 'boolean'],
            'product_page.sticky_bar' => ['required', 'boolean'],
            'product_page.price_flash' => ['required', 'boolean'],
            'footer.style' => ['required', Rule::in(array_keys(StorefrontConfig::FOOTER_STYLES))],
            'footer.text' => ['nullable', 'string', 'max:200'],
            'footer.show_contact' => ['required', 'boolean'],
            'extras.whatsapp.enabled' => ['required', 'boolean'],
            'extras.whatsapp.number' => ['nullable', 'required_if:extras.whatsapp.enabled,true', 'string', 'regex:/^\+?[0-9\s\-]{8,20}$/'],
            'extras.whatsapp.message' => ['nullable', 'string', 'max:200'],
            'extras.scroll_top' => ['required', 'boolean'],
            'home.announcement' => ['nullable', 'string', 'max:160'],
            'home.carousel.enabled' => ['required', 'boolean'],
            'home.carousel.autoplay' => ['required', 'boolean'],
            'home.carousel.interval' => ['required', 'integer', Rule::in(StorefrontConfig::CAROUSEL_INTERVALS)],
            'home.carousel.arrows' => ['required', 'boolean'],
            'home.carousel.dots' => ['required', 'boolean'],
            'home.carousel.height' => ['required', Rule::in(array_keys(StorefrontConfig::HERO_HEIGHTS))],
            'home.carousel.transition' => ['required', Rule::in(array_keys(StorefrontConfig::CAROUSEL_TRANSITIONS))],
            'home.carousel.speed' => ['required', Rule::in(array_keys(StorefrontConfig::SPEEDS))],
            'home.carousel.loop' => ['required', 'boolean'],
            'home.carousel.pause_on_hover' => ['required', 'boolean'],
            'home.carousel.text_position' => ['required', Rule::in(array_keys(StorefrontConfig::CAROUSEL_TEXT_POSITIONS))],
            'home.carousel.text_align' => ['required', Rule::in(array_keys(StorefrontConfig::HERO_ALIGNS))],
            'home.carousel.shade' => ['required', 'integer', 'between:0,'.StorefrontConfig::CAROUSEL_MAX_SHADE],
            'home.carousel.radius' => ['required', Rule::in(array_keys(StorefrontConfig::CAROUSEL_RADII))],
            'home.carousel.arrow_style' => ['required', Rule::in(array_keys(StorefrontConfig::CAROUSEL_ARROW_STYLES))],
            'home.carousel.dot_style' => ['required', Rule::in(array_keys(StorefrontConfig::CAROUSEL_DOT_STYLES))],
            'home.carousel.slides.*.enabled' => ['nullable', 'boolean'],
            'home.carousel.slides.*.starts_at' => ['nullable', 'date_format:Y-m-d'],
            'home.carousel.slides.*.ends_at' => ['nullable', 'date_format:Y-m-d'],
            'home.carousel.slides' => ['nullable', 'array', 'max:'.StorefrontConfig::MAX_SLIDES],
            'home.carousel.slides.*.id' => ['required', 'string'],
            'home.carousel.slides.*.title' => ['nullable', 'string', 'max:120'],
            'home.carousel.slides.*.subtitle' => ['nullable', 'string', 'max:200'],
            'home.carousel.slides.*.button' => ['nullable', 'string', 'max:40'],
            'home.carousel.slides.*.link' => ['nullable', 'string', 'max:255', 'regex:/^(\/|https?:\/\/)/'],
            'home.hero.enabled' => ['required', 'boolean'],
            'home.hero.overlay' => ['required', 'boolean'],
            'home.hero.background' => ['required', Rule::in(array_keys(StorefrontConfig::HERO_BACKGROUNDS))],
            'home.hero.gradient.from' => $hex,
            'home.hero.gradient.to' => $hex,
            'home.hero.gradient.direction' => ['required', Rule::in(array_keys(StorefrontConfig::GRADIENT_DIRECTIONS))],
            'home.hero.title' => ['nullable', 'string', 'max:120'],
            'home.hero.subtitle' => ['nullable', 'string', 'max:255'],
            'home.categories.enabled' => ['required', 'boolean'],
            'home.all_products.enabled' => ['required', 'boolean'],
            'home.all_products.per_page' => ['required', 'integer', Rule::in(StorefrontConfig::PER_PAGE)],
        ];

        foreach (['light', 'dark'] as $mode) {
            foreach (['background', 'surface', 'text'] as $key) {
                $rules["colors.{$mode}.{$key}"] = $hex;
            }
        }

        foreach (StorefrontConfig::HOME_SECTIONS as $key) {
            $rules += $section("home.sections.{$key}");
        }

        foreach (StorefrontConfig::PRODUCT_SECTIONS as $key) {
            $rules += $section("product.{$key}");
        }

        $data = $request->validate($rules, [
            'regex' => 'القيمة غير صالحة.',
            'primary_color.regex' => 'اللون يجب أن يكون بصيغة #RRGGBB.',
            'colors.accent.regex' => 'اللون يجب أن يكون بصيغة #RRGGBB.',
            'colors.*.*.regex' => 'اللون يجب أن يكون بصيغة #RRGGBB.',
            'extras.whatsapp.number.regex' => 'رقم واتساب غير صالح، اكتبه بالصيغة الدولية مثل 201001234567.',
            'extras.whatsapp.number.required_if' => 'أدخل رقم واتساب أو أوقف الزر.',
            'home.carousel.slides.*.link.regex' => 'الرابط يجب أن يبدأ بـ / أو http:// أو https://.',
        ]);

        $settings = StoreSetting::current();
        $slides = $this->normalizeSlides($settings, $data['home']['carousel']['slides'] ?? []);

        if ($data['home']['carousel']['enabled'] && $slides === []) {
            throw ValidationException::withMessages(['home.carousel.slides' => 'أضف شريحة واحدة على الأقل أو أوقف الكاروسيل.']);
        }

        // A hidden storefront is a broken storefront: at least one way to browse products must remain.
        $browsable = $data['home']['all_products']['enabled']
            || collect($data['home']['sections'])->contains(fn ($s) => (bool) $s['enabled']);

        if (! $browsable) {
            throw ValidationException::withMessages(['home.all_products.enabled' => 'فعّل قسم «كل المنتجات» أو قسمًا آخر لعرض المنتجات.']);
        }

        $settings->update([
            'primary_color' => strtolower($data['primary_color']),
            'storefront' => $this->normalize($data, $slides),
        ]);

        return back()->with('success', 'تم حفظ إعدادات واجهة المتجر.');
    }

    public function uploadMedia(Request $request, string $kind): RedirectResponse
    {
        $media = self::MEDIA[$kind] ?? abort(404);

        $request->validate(['file' => self::IMAGE_RULES], self::IMAGE_MESSAGES);

        $settings = StoreSetting::current();
        $this->deleteStored($settings->getRawOriginal($media['column']));
        $settings->update([$media['column'] => $request->file('file')->store('storefront', 'public')]);

        return back()->with('success', "تم رفع {$media['label']}.");
    }

    public function removeMedia(string $kind): RedirectResponse
    {
        $media = self::MEDIA[$kind] ?? abort(404);

        $settings = StoreSetting::current();
        $this->deleteStored($settings->getRawOriginal($media['column']));
        $settings->update([$media['column'] => null]);

        return back()->with('success', "تم حذف {$media['label']}.");
    }

    /** Adds a carousel slide with its image; titles and links are filled in the form and saved with it. */
    public function addSlide(Request $request): RedirectResponse
    {
        $request->validate(['file' => self::IMAGE_RULES], self::IMAGE_MESSAGES);

        $settings = StoreSetting::current();
        $config = $this->stored($settings);

        if (count($config['home']['carousel']['slides']) >= StorefrontConfig::MAX_SLIDES) {
            throw ValidationException::withMessages(['file' => 'الحد الأقصى '.StorefrontConfig::MAX_SLIDES.' شرائح.']);
        }

        $config['home']['carousel']['slides'][] = [
            'id' => (string) Str::uuid(),
            'image' => $request->file('file')->store('storefront', 'public'),
            'mobile_image' => null,
            'title' => '',
            'subtitle' => '',
            'button' => '',
            'link' => '',
            'enabled' => true,
            'starts_at' => null,
            'ends_at' => null,
        ];
        $settings->update(['storefront' => $config]);

        return back()->with('success', 'تمت إضافة الشريحة.');
    }

    /** A separate picture for phones, shown instead of the main one on narrow screens. */
    public function setSlideMobileImage(Request $request, string $id): RedirectResponse
    {
        $request->validate(['file' => self::IMAGE_RULES], self::IMAGE_MESSAGES);

        $settings = StoreSetting::current();
        $config = $this->stored($settings);
        $index = collect($config['home']['carousel']['slides'])->search(fn ($s) => $s['id'] === $id);

        abort_if($index === false, 404);

        $this->deleteStored($config['home']['carousel']['slides'][$index]['mobile_image'] ?? null);
        $config['home']['carousel']['slides'][$index]['mobile_image'] = $request->file('file')->store('storefront', 'public');
        $settings->update(['storefront' => $config]);

        return back()->with('success', 'تم رفع صورة الجوال.');
    }

    public function removeSlideMobileImage(string $id): RedirectResponse
    {
        $settings = StoreSetting::current();
        $config = $this->stored($settings);
        $index = collect($config['home']['carousel']['slides'])->search(fn ($s) => $s['id'] === $id);

        abort_if($index === false, 404);

        $this->deleteStored($config['home']['carousel']['slides'][$index]['mobile_image'] ?? null);
        $config['home']['carousel']['slides'][$index]['mobile_image'] = null;
        $settings->update(['storefront' => $config]);

        return back()->with('success', 'تم حذف صورة الجوال.');
    }

    public function removeSlide(string $id): RedirectResponse
    {
        $settings = StoreSetting::current();
        $config = $this->stored($settings);

        $slides = collect($config['home']['carousel']['slides']);
        $this->deleteStored($slides->firstWhere('id', $id)['image'] ?? null);
        $this->deleteStored($slides->firstWhere('id', $id)['mobile_image'] ?? null);

        $config['home']['carousel']['slides'] = $slides->reject(fn ($s) => $s['id'] === $id)->values()->all();
        $settings->update(['storefront' => $config]);

        return back()->with('success', 'تم حذف الشريحة.');
    }

    /** The stored tree without the computed image URLs. */
    private function stored(StoreSetting $settings): array
    {
        $config = $settings->storefront;
        $config['home']['carousel']['slides'] = array_map(
            fn ($slide) => collect($slide)->except(['image_url', 'mobile_image_url'])->all(),
            $config['home']['carousel']['slides'],
        );

        return $config;
    }

    /** Only files this feature uploaded are removed; external URLs are left alone. */
    private function deleteStored(?string $path): void
    {
        if (blank($path) || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return;
        }

        Storage::disk('public')->delete($path);
    }

    /**
     * Submitted slides keep their text but never their image: the picture always comes from what this
     * store uploaded, matched by id. Slides that were dropped from the form lose their file.
     *
     * @param  array<int, array<string, mixed>>  $submitted
     * @return array<int, array<string, mixed>>
     */
    private function normalizeSlides(StoreSetting $settings, array $submitted): array
    {
        $stored = collect($this->stored($settings)['home']['carousel']['slides'])->keyBy('id');
        $kept = [];

        foreach ($submitted as $slide) {
            $current = $stored->get($slide['id'] ?? null);

            if ($current === null || isset($kept[$current['id']])) {
                continue;
            }

            $starts = filled($slide['starts_at'] ?? null) ? (string) $slide['starts_at'] : null;
            $ends = filled($slide['ends_at'] ?? null) ? (string) $slide['ends_at'] : null;

            if ($starts && $ends && $ends < $starts) {
                throw ValidationException::withMessages(['home.carousel.slides.'.count($kept).'.ends_at' => 'تاريخ النهاية يجب أن يكون بعد تاريخ البداية.']);
            }

            $kept[$current['id']] = [
                'id' => $current['id'],
                'image' => $current['image'],
                'mobile_image' => $current['mobile_image'] ?? null,
                'title' => trim((string) ($slide['title'] ?? '')),
                'subtitle' => trim((string) ($slide['subtitle'] ?? '')),
                'button' => trim((string) ($slide['button'] ?? '')),
                'link' => trim((string) ($slide['link'] ?? '')),
                'enabled' => (bool) ($slide['enabled'] ?? true),
                'starts_at' => $starts,
                'ends_at' => $ends,
            ];
        }

        foreach ($stored->diffKeys($kept) as $dropped) {
            $this->deleteStored($dropped['image'] ?? null);
            $this->deleteStored($dropped['mobile_image'] ?? null);
        }

        return array_values($kept);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $slides
     * @return array<string, mixed>
     */
    private function normalize(array $data, array $slides): array
    {
        $lower = fn (?string $hex) => filled($hex) ? strtolower($hex) : null;
        $section = fn (array $s) => ['enabled' => (bool) $s['enabled'], 'limit' => (int) $s['limit']];

        return StorefrontConfig::merge([
            'theme' => $data['theme'],
            'color_mode' => $data['color_mode'],
            'colors' => [
                'accent' => strtolower($data['colors']['accent']),
                'light' => array_map($lower, $data['colors']['light'] ?? []),
                'dark' => array_map($lower, $data['colors']['dark'] ?? []),
            ],
            'design' => $data['design'],
            'header' => array_map(
                fn ($value) => is_string($value) ? $value : (bool) $value,
                $data['header'],
            ),
            'motion' => $data['motion'],
            'product_page' => array_map(fn ($value) => is_string($value) ? $value : (bool) $value, $data['product_page']),
            'layout' => [...$data['layout'], 'columns' => (int) $data['layout']['columns']],
            'cards' => array_map(fn ($value) => is_string($value) ? $value : (bool) $value, $data['cards']),
            'footer' => [
                'style' => $data['footer']['style'],
                'text' => trim((string) ($data['footer']['text'] ?? '')),
                'show_contact' => (bool) $data['footer']['show_contact'],
            ],
            'extras' => [
                'whatsapp' => [
                    'enabled' => (bool) $data['extras']['whatsapp']['enabled'],
                    // wa.me wants digits only, with the country code and no leading zeros or plus.
                    'number' => preg_replace('/\D+/', '', (string) ($data['extras']['whatsapp']['number'] ?? '')),
                    'message' => trim((string) ($data['extras']['whatsapp']['message'] ?? '')),
                ],
                'scroll_top' => (bool) $data['extras']['scroll_top'],
            ],
            'home' => [
                'announcement' => trim((string) ($data['home']['announcement'] ?? '')),
                'carousel' => [
                    'enabled' => (bool) $data['home']['carousel']['enabled'],
                    'autoplay' => (bool) $data['home']['carousel']['autoplay'],
                    'interval' => (int) $data['home']['carousel']['interval'],
                    'arrows' => (bool) $data['home']['carousel']['arrows'],
                    'dots' => (bool) $data['home']['carousel']['dots'],
                    'height' => $data['home']['carousel']['height'],
                    'transition' => $data['home']['carousel']['transition'],
                    'speed' => $data['home']['carousel']['speed'],
                    'loop' => (bool) $data['home']['carousel']['loop'],
                    'pause_on_hover' => (bool) $data['home']['carousel']['pause_on_hover'],
                    'text_position' => $data['home']['carousel']['text_position'],
                    'text_align' => $data['home']['carousel']['text_align'],
                    'shade' => (int) $data['home']['carousel']['shade'],
                    'radius' => $data['home']['carousel']['radius'],
                    'arrow_style' => $data['home']['carousel']['arrow_style'],
                    'dot_style' => $data['home']['carousel']['dot_style'],
                    'slides' => $slides,
                ],
                'hero' => [
                    'enabled' => (bool) $data['home']['hero']['enabled'],
                    'overlay' => (bool) $data['home']['hero']['overlay'],
                    'background' => $data['home']['hero']['background'],
                    'gradient' => [
                        'from' => ($data['home']['hero']['gradient']['from'] ?? null) ? strtolower($data['home']['hero']['gradient']['from']) : null,
                        'to' => ($data['home']['hero']['gradient']['to'] ?? null) ? strtolower($data['home']['hero']['gradient']['to']) : null,
                        'direction' => $data['home']['hero']['gradient']['direction'],
                    ],
                    'title' => trim((string) ($data['home']['hero']['title'] ?? '')),
                    'subtitle' => trim((string) ($data['home']['hero']['subtitle'] ?? '')),
                ],
                'categories' => ['enabled' => (bool) $data['home']['categories']['enabled']],
                'sections' => array_map($section, $data['home']['sections']),
                'all_products' => [
                    'enabled' => (bool) $data['home']['all_products']['enabled'],
                    'per_page' => (int) $data['home']['all_products']['per_page'],
                ],
            ],
            'product' => array_map($section, $data['product']),
        ]);
    }
}
