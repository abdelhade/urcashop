<?php

declare(strict_types=1);

use App\Http\Controllers\Tenant\AuthController;
use App\Http\Controllers\Tenant\BillingController;
use App\Http\Controllers\Tenant\CartController;
use App\Http\Controllers\Tenant\CategoryController;
use App\Http\Controllers\Tenant\CheckoutController;
use App\Http\Controllers\Tenant\CustomerAuthController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\IntegrationController;
use App\Http\Controllers\Tenant\OrderController;
use App\Http\Controllers\Tenant\OrderTrackingController;
use App\Http\Controllers\Tenant\PasswordResetController;
use App\Http\Controllers\Tenant\PaymentSettingsController;
use App\Http\Controllers\Tenant\ProductController;
use App\Http\Controllers\Tenant\ShippingZoneController;
use App\Http\Controllers\Tenant\StorefrontController;
use App\Http\Controllers\Tenant\StorefrontSettingsController;
use App\Http\Controllers\Tenant\WebhookController;
use App\Http\Middleware\EnsureStaffUser;
use App\Http\Middleware\EnsureTenantIsActive;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

$tenantMiddleware = [
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    EnsureTenantIsActive::class,
];

Broadcast::routes(['middleware' => [
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
]]);

require base_path('routes/channels.php');

// Payment webhooks: no session/CSRF and no "store active" gate — a payment that already happened must still be recorded.
Route::middleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class])
    ->post('/webhooks/{gateway}', WebhookController::class)
    ->whereIn('gateway', ['stripe', 'paymob'])
    ->name('tenant.webhooks');

Route::middleware($tenantMiddleware)->group(function () {
    // Storefront
    Route::get('/', [StorefrontController::class, 'home'])->name('tenant.home');
    Route::get('/products/{slug}', [StorefrontController::class, 'showProduct'])->name('tenant.products.show');

    // Cart & checkout (FR-CRT, FR-CHK)
    Route::get('/cart', [CartController::class, 'show'])->name('tenant.cart');
    Route::post('/cart/items', [CartController::class, 'store'])->name('tenant.cart.store');
    Route::patch('/cart/items/{item}', [CartController::class, 'update'])->whereNumber('item')->name('tenant.cart.update');
    Route::delete('/cart/items/{item}', [CartController::class, 'destroy'])->whereNumber('item')->name('tenant.cart.destroy');
    Route::get('/checkout', [CheckoutController::class, 'show'])->name('tenant.checkout');
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1')->name('tenant.checkout.store');
    Route::post('/quick-order', [CheckoutController::class, 'quickStore'])->middleware('throttle:10,1')->name('tenant.quick-order');

    // Order page by unguessable token (guest tracking link)
    Route::get('/orders/{token}', [OrderTrackingController::class, 'show'])->name('tenant.orders.show');
    Route::get('/orders/{token}/status', [OrderTrackingController::class, 'status'])->middleware('throttle:60,1')->name('tenant.orders.status');

    // Authentication & Impersonation
    Route::get('/impersonate/{token}', [AuthController::class, 'impersonate'])->name('tenant.impersonate');
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'showLogin'])->name('tenant.login');
        Route::post('/login', [AuthController::class, 'login'])->name('tenant.login.submit');
        Route::get('/forgot-password', [PasswordResetController::class, 'showForgot'])->name('tenant.password.request');
        Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('tenant.password.email');
        Route::get('/reset-password/{token}', [PasswordResetController::class, 'showReset'])->name('tenant.password.reset');
        Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('tenant.password.update');
        Route::get('/register', [CustomerAuthController::class, 'showRegister'])->name('tenant.register');
        Route::post('/register', [CustomerAuthController::class, 'register'])->middleware('throttle:10,1')->name('tenant.register.submit');
    });
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('tenant.logout');

    // Merchant Dashboard (Staff Only)
    Route::prefix('dashboard')
        ->middleware(EnsureStaffUser::class)
        ->group(function () {
            Route::get('/', [DashboardController::class, 'index'])->name('tenant.dashboard');
            Route::put('/settings', [DashboardController::class, 'updateSettings'])->name('tenant.settings.update');
            Route::get('/billing', [BillingController::class, 'index'])->name('tenant.billing.index');

            Route::get('/categories', [CategoryController::class, 'index'])->name('tenant.categories.index');
            Route::post('/categories', [CategoryController::class, 'store'])->name('tenant.categories.store');
            Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('tenant.categories.update');
            Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('tenant.categories.destroy');

            Route::get('/products', [ProductController::class, 'index'])->name('tenant.products.index');
            Route::get('/products/create', [ProductController::class, 'create'])->name('tenant.products.create');
            Route::post('/products', [ProductController::class, 'store'])->name('tenant.products.store');
            Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('tenant.products.edit');
            Route::post('/products/{product}', [ProductController::class, 'update'])->name('tenant.products.update');
            Route::patch('/variants/{variant}/stock', [ProductController::class, 'adjustStock'])->name('tenant.variants.stock');
            Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('tenant.products.destroy');

            Route::post('/integrations/{program}/stores', [IntegrationController::class, 'stores'])->whereIn('program', array_keys(IntegrationController::PROGRAMS))->middleware('throttle:20,1')->name('tenant.integrations.stores');
            Route::post('/integrations/{program}/sync', [IntegrationController::class, 'sync'])->whereIn('program', array_keys(IntegrationController::PROGRAMS))->middleware('throttle:10,1')->name('tenant.integrations.sync');

            Route::get('/orders', [OrderController::class, 'index'])->name('tenant.orders.index');
            Route::post('/orders/bulk', [OrderController::class, 'bulk'])->name('tenant.orders.bulk');
            Route::get('/orders/{order}', [OrderController::class, 'show'])->name('tenant.orders.admin.show');
            Route::put('/orders/{order}', [OrderController::class, 'update'])->name('tenant.orders.update');
            Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('tenant.orders.status.update');

            Route::get('/shipping', [ShippingZoneController::class, 'index'])->name('tenant.shipping.index');
            Route::post('/shipping', [ShippingZoneController::class, 'store'])->name('tenant.shipping.store');
            Route::put('/shipping/{zone}', [ShippingZoneController::class, 'update'])->name('tenant.shipping.update');
            Route::delete('/shipping/{zone}', [ShippingZoneController::class, 'destroy'])->name('tenant.shipping.destroy');

            Route::get('/storefront', [StorefrontSettingsController::class, 'edit'])->name('tenant.storefront.edit');
            Route::put('/storefront', [StorefrontSettingsController::class, 'update'])->name('tenant.storefront.update');
            Route::post('/storefront/media/{kind}', [StorefrontSettingsController::class, 'uploadMedia'])->whereIn('kind', ['logo', 'banner'])->name('tenant.storefront.media.upload');
            Route::delete('/storefront/media/{kind}', [StorefrontSettingsController::class, 'removeMedia'])->whereIn('kind', ['logo', 'banner'])->name('tenant.storefront.media.remove');
            Route::post('/storefront/slides', [StorefrontSettingsController::class, 'addSlide'])->name('tenant.storefront.slides.add');
            Route::post('/storefront/slides/{id}/mobile', [StorefrontSettingsController::class, 'setSlideMobileImage'])->name('tenant.storefront.slides.mobile.set');
            Route::delete('/storefront/slides/{id}/mobile', [StorefrontSettingsController::class, 'removeSlideMobileImage'])->name('tenant.storefront.slides.mobile.remove');
            Route::delete('/storefront/slides/{id}', [StorefrontSettingsController::class, 'removeSlide'])->name('tenant.storefront.slides.remove');

            Route::get('/payments', [PaymentSettingsController::class, 'edit'])->name('tenant.payments.edit');
            Route::put('/payments', [PaymentSettingsController::class, 'update'])->name('tenant.payments.update');
        });
});
