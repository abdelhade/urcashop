<?php

use App\Models\User;
use App\Services\PaymentService;
use App\Services\Platform\BillingService;
use App\Services\Platform\TenantLifecycle;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('orders:expire-payments', function () {
    $total = 0;

    tenancy()->runForMultiple(null, function () use (&$total) {
        if (Schema::hasTable('orders')) {
            $total += app(PaymentService::class)->expireStaleOrders();
        }
    });

    $this->info("Expired {$total} unpaid order(s) and released their stock.");
})->purpose('Cancel online-payment orders whose 15-minute stock hold has expired (all stores)');

Schedule::command('orders:expire-payments')->everyMinute()->withoutOverlapping();

Artisan::command('platform:make-admin {email} {--name=مدير المنصة} {--password=}', function (string $email) {
    $password = $this->option('password') ?: Str::password(16, symbols: false);

    $user = User::query()->updateOrCreate(
        ['email' => strtolower($email)],
        ['name' => $this->option('name'), 'password' => Hash::make($password), 'role' => 'super_admin'],
    );

    $this->info("Super admin ready: {$user->email}");
    if (! $this->option('password')) {
        $this->line("Password: {$password}");
    }
    $this->line('Login: '.rtrim((string) config('app.url'), '/').'/admin/login');
})->purpose('Create or reset a platform super admin (central database)');

Artisan::command('billing:issue-invoices', function (BillingService $billing) {
    $result = $billing->issueDueInvoices();

    $this->info("Usage invoices: issued {$result['issued']}, skipped {$result['skipped']}, failed {$result['failed']}.");
})->purpose('FR-PLT-09: issue usage invoices for invoice-plan stores at the threshold');

Artisan::command('billing:enforce', function (BillingService $billing) {
    $this->info('Marked '.$billing->enforceOverdue().' invoice(s) overdue.');
})->purpose('FR-PLT-11: mark past-due invoices overdue (stores keep running, customer data stays hidden)');

Artisan::command('tenants:purge-cancelled', function (TenantLifecycle $lifecycle) {
    $purged = $lifecycle->purgeExpired();

    $this->info('Purged '.count($purged).' store(s)'.($purged ? ': '.implode(', ', $purged) : '.'));
})->purpose('FR-PLT-12: permanently delete stores cancelled more than 30 days ago (database + files)');

Schedule::command('billing:issue-invoices')->monthlyOn((int) config('plans.billing.invoice_day', 15), '02:00')->withoutOverlapping();
Schedule::command('billing:enforce')->hourly()->withoutOverlapping();
Schedule::command('tenants:purge-cancelled')->dailyAt('04:00')->withoutOverlapping();
