<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use App\Support\StorefrontConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** Appearance of the public storefront: theme, colors, typography, header, media and which sections to show. */
class StorefrontSettingsController extends Controller
{
    /** Uploadable images: kind => [store_settings column, max size in KB]. */
    private const MEDIA = [
        'logo' => ['column' => 'logo_path', 'max' => 2048, 'label' => 'الشعار'],
        'banner' => ['column' => 'banner_path', 'max' => 4096, 'label' => 'صورة البانر'],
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
            'home.announcement' => ['nullable', 'string', 'max:160'],
            'home.hero.enabled' => ['required', 'boolean'],
            'home.hero.overlay' => ['required', 'boolean'],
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

        $data = $request->validate($rules, ['regex' => 'اللون يجب أن يكون بصيغة #RRGGBB.']);

        // A hidden storefront is a broken storefront: at least one way to browse products must remain.
        $browsable = $data['home']['all_products']['enabled']
            || collect($data['home']['sections'])->contains(fn ($s) => (bool) $s['enabled']);

        if (! $browsable) {
            throw ValidationException::withMessages(['home.all_products.enabled' => 'فعّل قسم «كل المنتجات» أو قسمًا آخر لعرض المنتجات.']);
        }

        $settings = StoreSetting::current();
        $settings->update([
            'primary_color' => strtolower($data['primary_color']),
            'storefront' => $this->normalize($data),
        ]);

        return back()->with('success', 'تم حفظ إعدادات واجهة المتجر.');
    }

    public function uploadMedia(Request $request, string $kind): RedirectResponse
    {
        $media = self::MEDIA[$kind] ?? abort(404);

        $request->validate(
            ['file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.$media['max']]],
            [
                'file.image' => 'الملف يجب أن يكون صورة.',
                'file.mimes' => 'الصيغ المسموحة: JPG وPNG وWEBP وGIF.',
                'file.max' => 'الحد الأقصى لحجم الصورة '.($media['max'] / 1024).' ميجابايت.',
            ],
        );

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

    /** Only files this feature uploaded are removed; external URLs are left alone. */
    private function deleteStored(?string $path): void
    {
        if (blank($path) || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return;
        }

        Storage::disk('public')->delete($path);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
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
            'home' => [
                'announcement' => trim((string) ($data['home']['announcement'] ?? '')),
                'hero' => [
                    'enabled' => (bool) $data['home']['hero']['enabled'],
                    'overlay' => (bool) $data['home']['hero']['overlay'],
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
