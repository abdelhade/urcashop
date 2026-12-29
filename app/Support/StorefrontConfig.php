<?php

namespace App\Support;

/** Appearance and section settings of the public storefront (stored as JSON on store_settings). */
final class StorefrontConfig
{
    public const THEMES = [
        'brutal' => 'Brutal',
        'radius' => 'Radius',
        'glass' => 'Glass',
        'minimal' => 'Minimal',
        'neo' => 'Neo',
        'retro' => 'Retro',
        'luxe' => 'Luxe',
    ];

    public const COLOR_MODES = [
        'light' => 'فاتح فقط',
        'dark' => 'داكن فقط',
        'both' => 'الاثنان (مع زر تبديل)',
    ];

    public const FONTS = [
        'cairo' => 'Cairo',
        'tajawal' => 'Tajawal',
        'almarai' => 'Almarai',
        'ibm_plex' => 'IBM Plex Sans Arabic',
        'changa' => 'Changa',
        'amiri' => 'Amiri (نسخ)',
    ];

    public const FONT_SIZES = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير'];

    public const RADII = ['theme' => 'حسب الثيم', 'none' => 'بدون', 'sm' => 'صغيرة', 'md' => 'متوسطة', 'lg' => 'كبيرة', 'xl' => 'دائرية'];

    public const DENSITIES = ['compact' => 'مضغوط', 'comfortable' => 'مريح', 'spacious' => 'واسع'];

    public const BUTTON_STYLES = ['solid' => 'مليء', 'outline' => 'حدود فقط', 'soft' => 'هادئ'];

    public const BUTTON_SHAPES = ['theme' => 'حسب الثيم', 'square' => 'حادة', 'rounded' => 'مستديرة', 'pill' => 'كبسولة'];

    public const HEADER_STYLES = ['surface' => 'سادة', 'transparent' => 'شفاف ضبابي', 'primary' => 'بلون المتجر'];

    public const REVEALS = ['none' => 'بدون', 'fade' => 'ظهور تدريجي', 'rise' => 'صعود للأعلى', 'zoom' => 'تكبير خفيف'];

    public const SPEEDS = ['fast' => 'سريعة', 'normal' => 'عادية', 'slow' => 'بطيئة'];

    public const CARD_HOVERS = ['none' => 'بدون', 'shadow' => 'ظل وتكبير الصورة', 'lift' => 'رفع البطاقة', 'zoom' => 'تكبير الصورة', 'glow' => 'توهج'];

    public const BUTTON_HOVERS = ['none' => 'بدون', 'lift' => 'رفع', 'grow' => 'تكبير', 'glow' => 'توهج'];

    public const HERO_MOTIONS = ['none' => 'بدون', 'zoom' => 'تقريب بطيء للصورة'];

    public const WIDTHS = ['narrow' => 'ضيق', 'normal' => 'عادي', 'wide' => 'عريض'];

    public const COLUMNS = [2, 3, 4, 5];

    public const HERO_HEIGHTS = ['compact' => 'صغير', 'normal' => 'متوسط', 'tall' => 'كبير'];

    public const HERO_BACKGROUNDS = ['solid' => 'لون واحد', 'gradient' => 'تدرج', 'image' => 'صورة'];

    public const GRADIENT_DIRECTIONS = ['diagonal' => 'مائل', 'horizontal' => 'أفقي', 'vertical' => 'رأسي'];

    public const HERO_ALIGNS = ['start' => 'بداية السطر', 'center' => 'في المنتصف'];

    public const TITLE_STYLES = ['bar' => 'شريط ملوّن', 'plain' => 'سادة', 'underline' => 'خط سفلي', 'center' => 'منتصف بخطوط جانبية'];

    public const IMAGE_RATIOS = ['square' => 'مربعة', 'portrait' => 'طولية', 'landscape' => 'عرضية'];

    public const CARD_STYLES = ['border' => 'بحدود', 'shadow' => 'بظل', 'flat' => 'مسطحة'];

    public const THUMBS = ['below' => 'أسفل الصورة', 'side' => 'بجانب الصورة', 'none' => 'بدون'];

    public const GALLERY_SIDES = ['start' => 'بداية السطر (يمين)', 'end' => 'نهاية السطر (يسار)'];

    public const ZOOMS = ['none' => 'بدون', 'hover' => 'تكبير عند تمرير الماوس', 'lightbox' => 'فتح بالحجم الكامل'];

    public const IMAGE_CHANGES = ['none' => 'بدون', 'fade' => 'ظهور تدريجي', 'slide' => 'انزلاق', 'zoom' => 'تكبير'];

    public const CART_FEEDBACKS = ['none' => 'بدون', 'pop' => 'نبضة على الزر والسلة', 'fly' => 'الصورة تطير إلى السلة'];

    /** Seconds each carousel slide stays on screen. */
    public const CAROUSEL_INTERVALS = [3, 5, 8, 12];

    public const MAX_SLIDES = 8;

    public const CAROUSEL_TRANSITIONS = ['fade' => 'تلاشي', 'slide' => 'انزلاق', 'zoom' => 'تكبير', 'none' => 'بدون حركة'];

    public const CAROUSEL_TEXT_POSITIONS = ['bottom' => 'أسفل', 'center' => 'المنتصف', 'top' => 'أعلى'];

    public const CAROUSEL_RADII = ['theme' => 'حسب الثيم', 'none' => 'بدون', 'md' => 'متوسطة', 'xl' => 'كبيرة'];

    public const CAROUSEL_ARROW_STYLES = ['circle' => 'دائرية', 'square' => 'مربعة', 'minimal' => 'بسيطة'];

    public const CAROUSEL_DOT_STYLES = ['dots' => 'نقاط', 'dashes' => 'شرطات', 'numbers' => 'أرقام'];

    public const CAROUSEL_MAX_SHADE = 80;

    public const FOOTER_STYLES = ['surface' => 'سادة', 'dark' => 'داكن', 'primary' => 'بلون المتجر'];

    /** Home sections that list products, in display order. */
    public const HOME_SECTIONS = ['best_sellers', 'most_visited', 'new_arrivals', 'on_sale'];

    /** Product page sections, in display order. */
    public const PRODUCT_SECTIONS = ['recommended', 'most_visited', 'new_arrivals'];

    public const LIMITS = [2, 3, 4, 6, 8, 12];

    public const PER_PAGE = [8, 12, 16, 24];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        $section = fn (bool $enabled) => ['enabled' => $enabled, 'limit' => 4];
        $palette = ['background' => null, 'surface' => null, 'text' => null];

        return [
            'theme' => 'radius',
            'color_mode' => 'both',
            'colors' => [
                'accent' => '#ec008c',
                'light' => $palette,
                'dark' => $palette,
            ],
            'design' => [
                'font' => 'cairo',
                'font_size' => 'md',
                'radius' => 'theme',
                'density' => 'comfortable',
                'button_style' => 'solid',
                'button_shape' => 'theme',
            ],
            'header' => [
                'sticky' => true,
                'style' => 'surface',
                'show_name' => true,
                'show_tagline' => true,
                'show_search' => true,
            ],
            'motion' => [
                'reveal' => 'none',
                'speed' => 'normal',
                'card_hover' => 'shadow',
                'button_hover' => 'none',
                'hero' => 'none',
            ],
            'layout' => [
                'width' => 'normal',
                'columns' => 4,
                'hero_height' => 'normal',
                'hero_align' => 'start',
                'section_title' => 'bar',
            ],
            'cards' => [
                'image_ratio' => 'square',
                'style' => 'border',
                'show_category' => true,
                'show_badges' => true,
                'show_compare_price' => true,
            ],
            'footer' => [
                'style' => 'surface',
                'text' => '',
                'show_contact' => true,
            ],
            'extras' => [
                'whatsapp' => ['enabled' => false, 'number' => '', 'message' => ''],
                'scroll_top' => false,
            ],
            'home' => [
                'announcement' => '',
                'carousel' => [
                    'enabled' => false,
                    'autoplay' => true,
                    'interval' => 5,
                    'arrows' => true,
                    'dots' => true,
                    'height' => 'normal',
                    'transition' => 'fade',
                    'speed' => 'normal',
                    'loop' => true,
                    'pause_on_hover' => true,
                    'text_position' => 'bottom',
                    'text_align' => 'start',
                    'shade' => 30,
                    'radius' => 'theme',
                    'arrow_style' => 'circle',
                    'dot_style' => 'dots',
                    'slides' => [],
                ],
                'hero' => [
                    'enabled' => true,
                    'title' => '',
                    'subtitle' => '',
                    'overlay' => true,
                    // solid = the theme's own look in the store's primary color.
                    'background' => 'solid',
                    // Empty colors follow the store's primary and accent colors.
                    'gradient' => ['from' => null, 'to' => null, 'direction' => 'diagonal'],
                ],
                'categories' => ['enabled' => true],
                'sections' => [
                    'best_sellers' => $section(false),
                    'most_visited' => $section(false),
                    'new_arrivals' => $section(false),
                    'on_sale' => $section(false),
                ],
                'all_products' => ['enabled' => true, 'per_page' => 12],
            ],
            'product_page' => [
                'thumbs' => 'below',
                'gallery_side' => 'start',
                'image_ratio' => 'square',
                'zoom' => 'none',
                'sticky_gallery' => false,
                'show_breadcrumb' => true,
                'show_category' => true,
                'show_sku' => true,
                'show_stock' => true,
                'show_share' => false,
                'show_trust' => false,
                'show_buy_now' => false,
                'sticky_bar' => false,
                'enter' => 'none',
                'image_change' => 'none',
                'cart_feedback' => 'none',
                'price_flash' => false,
            ],
            'product' => [
                'recommended' => $section(true),
                'most_visited' => $section(false),
                'new_arrivals' => $section(false),
            ],
        ];
    }

    /**
     * Slides that are switched on and inside their start/end dates (inclusive, store timezone).
     *
     * @param  array<int, array<string, mixed>>  $slides
     * @return array<int, array<string, mixed>>
     */
    public static function liveSlides(array $slides, ?string $today = null): array
    {
        $today ??= now()->toDateString();

        return array_values(array_filter($slides, function ($slide) use ($today) {
            if (! is_array($slide) || ($slide['enabled'] ?? true) === false) {
                return false;
            }

            $starts = $slide['starts_at'] ?? null;
            $ends = $slide['ends_at'] ?? null;

            return (blank($starts) || $starts <= $today) && (blank($ends) || $ends >= $today);
        }));
    }

    /**
     * Stored values laid over the defaults. Unknown keys are dropped so old or hand-edited JSON can't leak in.
     *
     * @param  array<string, mixed>|null  $stored
     * @return array<string, mixed>
     */
    public static function merge(?array $stored): array
    {
        $merged = self::overlay(self::defaults(), $stored ?? []);

        // Gradient options were removed; map values saved before that onto their flat equivalents.
        if (($merged['design']['button_style'] ?? null) === 'gradient') {
            $merged['design']['button_style'] = 'solid';
        }
        if (($merged['motion']['hero'] ?? null) === 'shift') {
            $merged['motion']['hero'] = 'none';
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    private static function overlay(array $base, array $over): array
    {
        foreach ($base as $key => $default) {
            if (! array_key_exists($key, $over)) {
                continue;
            }

            if (is_array($default)) {
                // An empty default is a free-form list (carousel slides): taken as stored, the controller validates it.
                if ($default === []) {
                    $base[$key] = is_array($over[$key]) ? array_values($over[$key]) : [];
                } elseif (is_array($over[$key])) {
                    $base[$key] = self::overlay($default, $over[$key]);
                }

                continue;
            }

            $base[$key] = $over[$key];
        }

        return $base;
    }
}
