<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Central\MerchantOnboardingController;
use App\Http\Middleware\EnsureSuperAdmin;
use Illuminate\Support\Facades\Route;

foreach (config('tenancy.central_domains') as $domain) {
    Route::domain($domain)->group(function () {
        Route::get('/', [MerchantOnboardingController::class, 'welcome'])->name('central.welcome');
        Route::get('/register/check-subdomain', [MerchantOnboardingController::class, 'checkSubdomain'])
            ->middleware('throttle:60,1')
            ->name('central.check-subdomain');
        Route::get('/register/google', [MerchantOnboardingController::class, 'redirectToGoogle'])
            ->middleware('throttle:20,1')
            ->name('central.google.redirect');
        Route::get('/register/google/callback', [MerchantOnboardingController::class, 'handleGoogleCallback'])
            ->middleware('throttle:20,1')
            ->name('central.google.callback');
        Route::post('/register/otp', [MerchantOnboardingController::class, 'sendOtp'])
            ->middleware('throttle:10,1')
            ->name('central.register.otp');
        Route::post('/register', [MerchantOnboardingController::class, 'register'])
            ->middleware('throttle:10,1')
            ->name('central.register');

        // M5: platform admin (super_admin only).
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
            Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');
            Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

            Route::middleware(['auth', EnsureSuperAdmin::class])->group(function () {
                Route::get('/', AdminDashboardController::class)->name('dashboard');

                Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index');
                Route::get('/tenants/{tenant}', [TenantController::class, 'show'])->name('tenants.show');
                Route::post('/tenants/{tenant}/suspend', [TenantController::class, 'suspend'])->name('tenants.suspend');
                Route::post('/tenants/{tenant}/activate', [TenantController::class, 'activate'])->name('tenants.activate');
                Route::put('/tenants/{tenant}/plan', [TenantController::class, 'updatePlan'])->name('tenants.plan');
                Route::post('/tenants/{tenant}/wallet-topup', [TenantController::class, 'topUpWallet'])->name('tenants.wallet-topup');
                Route::post('/tenants/{tenant}/setup-fee-paid', [TenantController::class, 'recordSetupFee'])->name('tenants.setup-fee-paid');
                Route::post('/tenants/{tenant}/annual-paid', [TenantController::class, 'recordAnnual'])->name('tenants.annual-paid');
                Route::post('/tenants/{tenant}/issue-usage-invoice', [TenantController::class, 'issueUsageInvoice'])->name('tenants.issue-usage-invoice');
                Route::post('/tenants/{tenant}/impersonate', [TenantController::class, 'impersonate'])->middleware('throttle:20,1')->name('tenants.impersonate');
                Route::post('/tenants/{tenant}/cancel', [TenantController::class, 'cancel'])->name('tenants.cancel');
                Route::post('/tenants/{tenant}/restore', [TenantController::class, 'restore'])->name('tenants.restore');

                Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
                Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
                Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
                Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');

                Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
                Route::post('/invoices/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
                Route::post('/invoices/{invoice}/approve', [InvoiceController::class, 'approve'])->name('invoices.approve');
                Route::post('/invoices/{invoice}/paid', [InvoiceController::class, 'markPaid'])->name('invoices.paid');
                Route::post('/invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');

                Route::get('/audit', [AuditLogController::class, 'index'])->name('audit.index');
            });
        });
    });
}
