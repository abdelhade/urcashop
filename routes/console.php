<?php

use App\Models\User;
use App\Services\PaymentService;
use App\Services\Platform\BillingService;
use App\Services\Platform\TenantLifecycle;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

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

Artisan::command('billing:issue-invoices {--month= : YYYY-MM, defaults to last month}', function (BillingService $billing) {
    $month = $this->option('month')
        ? CarbonImmutable::createFromFormat('Y-m', $this->option('month'))->startOfMonth()
        : CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth();

    $result = $billing->issueForMonth($month);

    $this->info("{$month->format('Y-m')}: issued {$result['issued']}, skipped {$result['skipped']}, failed {$result['failed']}.");
})->purpose('FR-PLT-09: issue monthly merchant invoices (plan fee + commission on delivered sales)');

Artisan::command('billing:enforce', function (BillingService $billing) {
    $this->info('Suspended '.$billing->enforceOverdue().' store(s) with overdue invoices.');
})->purpose('FR-PLT-11: mark past-due invoices overdue and suspend their stores');

Artisan::command('tenants:purge-cancelled', function (TenantLifecycle $lifecycle) {
    $purged = $lifecycle->purgeExpired();

    $this->info('Purged '.count($purged).' store(s)'.($purged ? ': '.implode(', ', $purged) : '.'));
})->purpose('FR-PLT-12: permanently delete stores cancelled more than 30 days ago (database + files)');

Schedule::command('billing:issue-invoices')->monthlyOn(1, '02:00')->withoutOverlapping();
Schedule::command('billing:enforce')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('tenants:purge-cancelled')->dailyAt('04:00')->withoutOverlapping();
