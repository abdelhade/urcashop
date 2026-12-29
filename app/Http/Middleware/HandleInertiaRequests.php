<?php

namespace App\Http\Middleware;

use App\Models\StoreSetting;
use App\Services\CartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $isTenant = tenancy()->initialized;
        $storeSettings = null;

        if ($isTenant && Schema::hasTable('store_settings')) {
            $storeSettings = StoreSetting::current();
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => fn () => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'role' => $request->user()->role ?? null,
                ] : null,
            ],
            'tenant' => fn () => $isTenant ? [
                'id' => tenant('id'),
                'name' => $storeSettings?->store_name ?? tenant('name'),
                'plan' => tenant('plan') ?? 'free',
                'status' => tenant('status') ?? 'active',
                'currency' => $storeSettings?->currency ?? 'EGP',
                'locale' => $storeSettings?->locale ?? 'ar',
                'onboarding_completed' => (bool) ($storeSettings?->onboarding_completed ?? false),
                'billing' => tenant()?->billingSummary(),
            ] : null,
            'platformSupport' => fn () => $isTenant && (bool) $request->session()->get('platform_support', false),
            'cartCount' => fn () => $isTenant && Schema::hasTable('carts') ? app(CartService::class)->count($request) : 0,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
