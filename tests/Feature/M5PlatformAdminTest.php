<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\MerchantInvoice;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\TenantMetrics;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\DeletingTenant;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\TestCase;

class M5PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://localhost';

    private User $admin;

    /** @var array<string, array{gmv: float, orders: int, currency: string}> */
    private array $sales = [];

    protected function setUp(): void
    {
        parent::setUp();

        // No real store databases in tests: the create/delete database pipelines are faked.
        Event::fake([TenantCreated::class, DeletingTenant::class, TenantDeleted::class]);

        $this->admin = User::factory()->create(['role' => 'super_admin', 'email' => 'admin@urcashop.test']);

        // Store databases aren't created in tests; metrics come from this fake.
        $test = $this;
        $this->app->instance(TenantMetrics::class, new class($test) extends TenantMetrics
        {
            public function __construct(private M5PlatformAdminTest $test) {}

            public function deliveredSales(Tenant $tenant, CarbonInterface $from, CarbonInterface $to): array
            {
                return $this->test->salesFor($tenant->id);
            }

            public function snapshot(Tenant $tenant): ?array
            {
                return null;
            }

            public function ownerId(Tenant $tenant): ?string
            {
                return '7';
            }
        });
    }

    /** @return array{gmv: float, orders: int, currency: string} */
    public function salesFor(string $id): array
    {
        return $this->sales[$id] ?? ['gmv' => 0.0, 'orders' => 0, 'currency' => 'EGP'];
    }

    public function test_admin_area_is_for_super_admins_only(): void
    {
        $this->get(self::BASE.'/admin')->assertRedirect('/admin/login');

        $merchant = User::factory()->create(['role' => 'user', 'password' => 'secret-pass']);
        $this->actingAs($merchant)->get(self::BASE.'/admin/tenants')->assertForbidden();
        auth()->logout();

        $this->post(self::BASE.'/admin/login', ['email' => $merchant->email, 'password' => 'secret-pass'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(self::BASE.'/admin/login', ['email' => $this->admin->email, 'password' => 'password'])
            ->assertRedirect('/admin');
        $this->assertAuthenticatedAs($this->admin);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.login', 'user_id' => $this->admin->id]);
    }

    public function test_suspend_and_reactivate_are_audited(): void
    {
        $tenant = $this->tenant('noor');

        $this->actingAs($this->admin)
            ->post(self::BASE.'/admin/tenants/noor/suspend', ['reason' => 'policy', 'note' => 'بلاغ'])
            ->assertSessionHasNoErrors();

        $this->assertSame('suspended', $tenant->fresh()->status);
        $this->assertSame('policy', $tenant->fresh()->suspended_reason);
        $this->assertDatabaseHas('audit_logs', ['action' => 'tenant.suspended', 'tenant_id' => 'noor', 'user_id' => $this->admin->id]);

        $this->actingAs($this->admin)->post(self::BASE.'/admin/tenants/noor/activate')->assertSessionHasNoErrors();

        $this->assertSame('active', $tenant->fresh()->status);
        $this->assertNull($tenant->fresh()->suspended_reason);
    }

    public function test_plan_changes_and_plan_edits_apply_to_the_store_immediately(): void
    {
        $tenant = $this->tenant('noor');
        $this->assertSame(25, $tenant->maxProducts());
        $this->assertFalse($tenant->planAllows('payment_gateways'));

        $this->actingAs($this->admin)
            ->put(self::BASE.'/admin/tenants/noor/plan', ['plan' => 'basic', 'billing_cycle' => 'yearly'])
            ->assertSessionHasNoErrors();

        $tenant = $tenant->fresh();
        $this->assertSame('basic', $tenant->plan);
        $this->assertSame('yearly', $tenant->billing_cycle);
        $this->assertTrue($tenant->planAllows('payment_gateways'));

        $basic = Plan::query()->where('key', 'basic')->first();
        $this->actingAs($this->admin)->put(self::BASE."/admin/plans/{$basic->id}", [
            'name' => $basic->name,
            'price_monthly' => 349,
            'price_yearly' => 3490,
            'commission_percent' => 1.5,
            'max_products' => 800,
            'max_staff' => 3,
            'features' => ['payment_gateways' => true],
            'is_active' => true,
            'is_public' => true,
        ])->assertSessionHasNoErrors();

        $this->assertSame(800, $tenant->fresh()->maxProducts());
        $this->assertSame(0.015, $tenant->fresh()->planConfig()['commission_rate']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan.updated']);

        $this->actingAs($this->admin)
            ->put(self::BASE.'/admin/tenants/noor/plan', ['plan' => 'nope', 'billing_cycle' => 'monthly'])
            ->assertSessionHasErrors('plan');
    }

    public function test_cancel_needs_typed_confirmation_and_store_is_purged_after_retention(): void
    {
        $tenant = $this->tenant('noor');
        $this->tenant('later');

        $this->actingAs($this->admin)->post(self::BASE.'/admin/tenants/noor/cancel', ['confirm' => 'wrong'])->assertSessionHasErrors('confirm');
        $this->assertSame('active', $tenant->fresh()->status);

        $this->actingAs($this->admin)->post(self::BASE.'/admin/tenants/noor/cancel', ['confirm' => 'noor'])->assertSessionHasNoErrors();
        $tenant = $tenant->fresh();
        $this->assertSame('cancelled', $tenant->status);
        $this->assertSame(30, (int) round($tenant->cancelled_at->diffInDays($tenant->purge_at)));

        $this->actingAs($this->admin)->post(self::BASE.'/admin/tenants/noor/restore')->assertSessionHasNoErrors();
        $this->assertSame('active', $tenant->fresh()->status);
        $this->assertNull($tenant->fresh()->purge_at);

        $this->actingAs($this->admin)->post(self::BASE.'/admin/tenants/noor/cancel', ['confirm' => 'noor']);
        $this->travel(10)->days();
        $this->actingAs($this->admin)->post(self::BASE.'/admin/tenants/later/cancel', ['confirm' => 'later']);

        $this->travel(21)->days();
        auth()->forgetGuards();
        $this->artisan('tenants:purge-cancelled')->assertSuccessful();

        $this->assertNull(Tenant::find('noor'));
        $this->assertNotNull(Tenant::find('later'), 'still inside its 30-day retention');
        $this->assertDatabaseHas('audit_logs', ['action' => 'tenant.purged', 'tenant_id' => 'noor', 'user_id' => null]);
        Event::assertDispatched(TenantDeleted::class);
    }

    public function test_monthly_invoices_charge_plan_fee_plus_commission_once(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 15));

        $this->tenant('basic-shop', 'basic');
        $this->tenant('free-quiet', 'free');
        $this->tenant('free-busy', 'free');
        $this->tenant('vip', 'enterprise');
        $this->tenant('yearly', 'pro', ['billing_cycle' => 'yearly']);
        $this->tenant('demo-like', 'basic', ['is_demo' => true]);

        $this->sales = [
            'basic-shop' => ['gmv' => 10000.0, 'orders' => 4, 'currency' => 'EGP'],
            'free-busy' => ['gmv' => 2500.0, 'orders' => 3, 'currency' => 'EGP'],
            'demo-like' => ['gmv' => 99999.0, 'orders' => 9, 'currency' => 'EGP'],
        ];

        $this->travelTo(now()->setDate(2026, 12, 3));
        $this->artisan('billing:issue-invoices', ['--month' => '2026-11'])->assertSuccessful();

        $basic = MerchantInvoice::query()->where('tenant_id', 'basic-shop')->firstOrFail();
        $this->assertSame('299.00', (string) $basic->subscription_amount);
        $this->assertSame('100.00', (string) $basic->commission_amount);
        $this->assertSame('399.00', (string) $basic->total);
        $this->assertSame('issued', $basic->status);
        $this->assertSame(sprintf('INV-202611-%05d', $basic->id), $basic->number);
        $this->assertSame('2026-11-01', $basic->period_start->toDateString());

        $this->assertSame('50.00', (string) MerchantInvoice::query()->where('tenant_id', 'free-busy')->value('total'));
        $this->assertFalse(MerchantInvoice::query()->where('tenant_id', 'free-quiet')->exists(), 'nothing owed → no invoice');
        $this->assertFalse(MerchantInvoice::query()->where('tenant_id', 'demo-like')->exists(), 'demo stores are never billed');
        $this->assertSame('review', MerchantInvoice::query()->where('tenant_id', 'vip')->value('status'));

        $yearly = MerchantInvoice::query()->where('tenant_id', 'yearly')->firstOrFail();
        $this->assertSame('7990.00', (string) $yearly->subscription_amount);
        $this->assertSame('2027-11-01', Tenant::find('yearly')->current_period_ends_at->toDateString());

        $this->artisan('billing:issue-invoices', ['--month' => '2026-11'])->assertSuccessful();
        $this->assertSame(4, MerchantInvoice::query()->count(), 're-running the same month issues nothing new');

        $this->travelTo(now()->setDate(2027, 1, 2));
        $this->sales = [];
        $this->artisan('billing:issue-invoices', ['--month' => '2026-12'])->assertSuccessful();
        $this->assertFalse(MerchantInvoice::query()->where('tenant_id', 'yearly')->whereDate('period_start', '2026-12-01')->exists(), 'yearly fee is charged once per term');
        $this->assertSame('299.00', (string) MerchantInvoice::query()->where('tenant_id', 'basic-shop')->whereDate('period_start', '2026-12-01')->value('total'));
    }

    public function test_overdue_invoice_suspends_store_and_payment_reactivates_it(): void
    {
        $this->travelTo(now()->subMonths(2));
        $tenant = $this->tenant('late', 'basic');
        $this->travelBack();

        $this->artisan('billing:issue-invoices', ['--month' => now()->subMonthNoOverflow()->format('Y-m')]);
        $invoice = MerchantInvoice::query()->where('tenant_id', 'late')->firstOrFail();

        $this->artisan('billing:enforce');
        $this->assertSame('active', $tenant->fresh()->status, 'still within the grace period');

        $this->travel(15)->days();
        $this->artisan('billing:enforce')->assertSuccessful();

        $this->assertSame('overdue', $invoice->fresh()->status);
        $this->assertSame('suspended', $tenant->fresh()->status);
        $this->assertSame('unpaid_invoice', $tenant->fresh()->suspended_reason);

        $this->actingAs($this->admin)->post(self::BASE."/admin/invoices/{$invoice->id}/paid")->assertSessionHasNoErrors();

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('active', $tenant->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.paid', 'tenant_id' => 'late']);
    }

    public function test_impersonation_issues_a_support_token_and_is_audited(): void
    {
        $this->tenant('noor');

        $response = $this->actingAs($this->admin)->post(self::BASE.'/admin/tenants/noor/impersonate');

        $token = DB::table('tenant_user_impersonation_tokens')->where('tenant_id', 'noor')->first();
        $this->assertNotNull($token);
        $this->assertSame('7', (string) $token->user_id);
        $this->assertStringContainsString('support=1', $token->redirect_url);
        $response->assertRedirect("http://noor.localhost/impersonate/{$token->token}");
        $this->assertDatabaseHas('audit_logs', ['action' => 'tenant.impersonated', 'tenant_id' => 'noor', 'user_id' => $this->admin->id]);
    }

    public function test_free_plan_cannot_be_disabled_or_deleted(): void
    {
        $free = Plan::query()->where('key', 'free')->first();

        $this->actingAs($this->admin)->put(self::BASE."/admin/plans/{$free->id}", [
            'name' => $free->name,
            'commission_percent' => 2,
            'is_active' => false,
            'is_public' => true,
        ])->assertSessionHasErrors('is_active');

        $this->actingAs($this->admin)->delete(self::BASE."/admin/plans/{$free->id}");
        $this->assertNotNull($free->fresh());
        $this->assertSame(0, AuditLog::query()->where('action', 'plan.deleted')->count());
    }

    /** @param array<string, mixed> $extra */
    private function tenant(string $id, string $plan = 'free', array $extra = []): Tenant
    {
        $tenant = Tenant::create(['id' => $id, 'name' => ucfirst($id), 'plan' => $plan, 'status' => 'active'] + $extra);
        $tenant->domains()->create(['domain' => "{$id}.localhost"]);

        return $tenant;
    }
}
