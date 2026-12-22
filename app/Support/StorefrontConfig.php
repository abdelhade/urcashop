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

    public const BUTTON_STYLES = ['solid' => 'مليء', 'outline' => 'حدود فقط', 'gradient' => 'متدرّج', 'soft' => 'هادئ'];

    public const BUTTON_SHAPES = ['theme' => 'حسب الثيم', 'square' => 'حادة', 'rounded' => 'مستديرة', 'pill' => 'كبسولة'];

    public const HEADER_STYLES = ['surface' => 'سادة', 'transparent' => 'شفاف ضبابي', 'primary' => 'بلون المتجر'];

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
            'home' => [
                'announcement' => '',
                'hero' => ['enabled' => true, 'title' => '', 'subtitle' => '', 'overlay' => true],
                'categories' => ['enabled' => true],
                'sections' => [
                    'best_sellers' => $section(false),
                    'most_visited' => $section(false),
                    'new_arrivals' => $section(false),
                    'on_sale' => $section(false),
                ],
                'all_products' => ['enabled' => true, 'per_page' => 12],
            ],
            'product' => [
                'recommended' => $section(true),
                'most_visited' => $section(false),
                'new_arrivals' => $section(false),
            ],
        ];
    }

    /**
     * Stored values laid over the defaults. Unknown keys are dropped so old or hand-edited JSON can't leak in.
     *
     * @param  array<string, mixed>|null  $stored
     * @return array<string, mixed>
     */
    public static function merge(?array $stored): array
    {
        return self::overlay(self::defaults(), $stored ?? []);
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
                if (is_array($over[$key])) {
                    $base[$key] = self::overlay($default, $over[$key]);
                }

                continue;
            }

            $base[$key] = $over[$key];
        }

        return $base;
    }
}
