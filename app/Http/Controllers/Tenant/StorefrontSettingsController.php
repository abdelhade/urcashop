<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use App\Support\StorefrontConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** Appearance of the public storefront: theme, colors, light/dark and which sections to show. */
class StorefrontSettingsController extends Controller
{
    public function edit(): InertiaResponse
    {
        $settings = StoreSetting::current();

        return Inertia::render('Tenant/Dashboard/Storefront/Index', [
            'settings' => [
                'primary_color' => $settings->primary_color ?: '#00aeef',
                'storefront' => $settings->storefront,
            ],
            'themes' => StorefrontConfig::THEMES,
            'colorModes' => StorefrontConfig::COLOR_MODES,
            'limits' => StorefrontConfig::LIMITS,
            'perPage' => StorefrontConfig::PER_PAGE,
            'defaults' => StorefrontConfig::defaults(),
            'storeName' => $settings->store_name,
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
            'home.announcement' => ['nullable', 'string', 'max:160'],
            'home.hero.enabled' => ['required', 'boolean'],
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
            'home' => [
                'announcement' => trim((string) ($data['home']['announcement'] ?? '')),
                'hero' => [
                    'enabled' => (bool) $data['home']['hero']['enabled'],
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
