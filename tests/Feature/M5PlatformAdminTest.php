<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\MerchantInvoice;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Platform\BillingService;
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

        // Tenant metrics come from this fake (no store databases in tests).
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

    private function billing(): BillingService
    {
        return app(BillingService::class);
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
        $this->assertSame(25, $tenant->maxCompletedOrders());
        $this->assertFalse($tenant->freeLimitReached());
        $this->assertFalse($tenant->planAllows('payment_gateways'));

        $this->actingAs($this->admin)
            ->put(self::BASE.'/admin/tenants/noor/plan', ['plan' => 'prepaid'])
            ->assertSessionHasNoErrors();

        $tenant = $tenant->fresh();
        $this->assertSame('prepaid', $tenant->plan);
        $this->assertSame('monthly', $tenant->billing_cycle);
        $this->assertTrue($tenant->planAllows('payment_gateways'));
        $this->assertNull($tenant->maxCompletedOrders());
        $this->assertSame(2.0, $tenant->effectiveOrderFee());

        $prepaid = Plan::query()->where('key', 'prepaid')->first();
        $this->actingAs($this->admin)->put(self::BASE."/admin/plans/{$prepaid->id}", [
            'name' => $prepaid->name,
            'billing_mode' => 'prepaid',
            'price_monthly' => 0,
            'price_yearly' => 0,
            'order_fee' => 2.5,
            'discount_percent' => 0,
            'setup_fee' => 0,
            'invoice_threshold' => null,
            'max_completed_orders' => null,
            'max_products' => null,
            'max_staff' => null,
            'features' => ['payment_gateways' => true],
            'is_active' => true,
            'is_public' => true,
        ])->assertSessionHasNoErrors();

        $this->assertSame(2.5, $tenant->fresh()->effectiveOrderFee());
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan.updated']);

        $this->actingAs($this->admin)
            ->put(self::BASE.'/admin/tenants/noor/plan', ['plan' => 'nope'])
            ->assertSessionHasErrors('plan');
    }

    public function test_free_plan_cap_is_25_completed_orders(): void
    {
        $tenant = $this->tenant('free-shop');
        $billing = $this->billing();

        for ($i = 1; $i <= 24; $i++) {
            $billing->recordCompletedOrder($tenant, "order:{$i}", "#{$i}");
        }

        $this->assertSame(24, $tenant->fresh()->completed_orders_count);
        $this->assertFalse($tenant->fresh()->freeLimitReached());

        $billing->recordCompletedOrder($tenant, 'order:25', '#25');

        $this->assertSame(25, $tenant->fresh()->completed_orders_count);
        $this->assertSame('prepaid', $tenant->fresh()->plan);
        $this->assertSame(2.0, $tenant->fresh()->effectiveOrderFee());
    }

    public function test_prepaid_wallet_debits_two_pounds_per_completed_order(): void
    {
        $tenant = $this->tenant('prepaid-shop', 'prepaid', ['wallet_balance' => 5]);
        $billing = $this->billing();

        $this->assertFalse($tenant->customerDataLocked());

        $first = $billing->recordCompletedOrder($tenant, 'order:1', '#1001');
        $this->assertTrue($first['charged']);
        $this->assertSame(2.0, $first['fee']);
        $this->assertSame('3.00', (string) $tenant->fresh()->wallet_balance);

        // Idempotent per order reference.
        $this->assertFalse($billing->recordCompletedOrder($tenant, 'order:1', '#1001')['charged']);
        $this->assertSame('3.00', (string) $tenant->fresh()->wallet_balance);

        $billing->recordCompletedOrder($tenant, 'order:2', '#1002');
        $this->assertSame('1.00', (string) $tenant->fresh()->wallet_balance);
        $this->assertSame(2, $tenant->fresh()->completed_orders_count);
        // Balance below one order fee: customer data becomes hidden.
        $this->assertTrue($tenant->fresh()->customerDataLocked());

        $billing->topUpWallet($tenant, 10, 'تحويل بنكي');
        $this->assertSame('11.00', (string) $tenant->fresh()->wallet_balance);
        $this->assertFalse($tenant->fresh()->customerDataLocked());
        $this->assertSame(1, Tenant::find('prepaid-shop')->walletTransactions()->where('type', WalletTransaction::TYPE_TOPUP)->count());

        // Refunding a delivered order reverses the fee.
        $this->assertTrue($billing->reverseCompletedOrder($tenant, 'order:2', 2.0, '#1002'));
        $this->assertSame('13.00', (string) $tenant->fresh()->wallet_balance);
        $this->assertSame(1, $tenant->fresh()->completed_orders_count);
    }

    public function test_invoice_plan_setup_fee_discount_and_threshold_invoice(): void
    {
        $tenant = $this->tenant('invoice-shop', 'invoice');
        $billing = $this->billing();

        // No overdue invoice yet: customer data is visible.
        $this->assertFalse($tenant->fresh()->customerDataLocked());

        $setup = $billing->recordSetupFeePaid($tenant);
        $this->assertSame(MerchantInvoice::TYPE_SETUP, $setup->type);
        $this->assertSame('2000.00', (string) $setup->total);
        $this->assertSame(MerchantInvoice::STATUS_PAID, $setup->status);
        $this->assertNotNull($tenant->fresh()->setup_fee_paid_at);
        $this->assertFalse($tenant->fresh()->customerDataLocked());

        // Accrue up to just below the 4000 threshold, then one more completed order (1.60 after 20% discount).
        $tenant->fresh()->update([
            'unbilled_amount' => 3998.40,
            'unbilled_orders_count' => 2499,
            'unbilled_since' => now()->subDays(20),
        ]);

        $result = $billing->recordCompletedOrder($tenant, 'order:2500', '#3500');
        $this->assertTrue($result['charged']);
        $this->assertSame(1.6, $result['fee']);

        $invoice = $result['invoice'];
        $this->assertNotNull($invoice, 'reaching 4000 issues the invoice immediately');
        $this->assertSame(MerchantInvoice::TYPE_USAGE, $invoice->type);
        $this->assertSame('4000.00', (string) $invoice->total);
        $this->assertSame(2500, $invoice->orders_count);
        $this->assertSame('1.60', (string) $invoice->order_fee);
        $this->assertSame('0.00', (string) $tenant->fresh()->unbilled_amount);

        // During the 2-day grace period orders stay visible; once past due they blur.
        $this->assertFalse($tenant->fresh()->customerDataLocked());
        $invoice->update(['due_at' => now()->subMinute()]);
        $this->assertTrue($tenant->fresh()->customerDataLocked());

        // Recording a receipt voucher (سند قبض) automatically settles the overdue invoice and unlocks orders.
        $billing->topUpWallet($tenant, 4000);
        $this->assertSame(MerchantInvoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertSame('0.00', (string) $tenant->fresh()->wallet_balance);
        $this->assertFalse($tenant->fresh()->customerDataLocked());

        $this->assertSame(MerchantInvoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertFalse($tenant->fresh()->customerDataLocked());
    }

    public function test_invoice_plan_manual_issue_and_void_restores_accrual(): void
    {
        $tenant = $this->tenant('invoice-manual', 'invoice', ['setup_fee_paid_at' => now()]);
        $billing = $this->billing();

        $billing->recordCompletedOrder($tenant, 'order:1', '#1001');
        $billing->recordCompletedOrder($tenant, 'order:2', '#1002');

        $this->assertSame('3.20', (string) $tenant->fresh()->unbilled_amount);
        $this->assertNull($billing->issueAccruedInvoice($tenant), 'below threshold: no automatic invoice');

        $invoice = $billing->issueAccruedInvoice($tenant, force: true);
        $this->assertNotNull($invoice);
        $this->assertSame('3.20', (string) $invoice->total);
        $this->assertSame(2, $invoice->orders_count);
        $this->assertSame('0.00', (string) $tenant->fresh()->unbilled_amount);

        $billing->void($invoice, 'test');
        $this->assertSame('3.20', (string) $tenant->fresh()->unbilled_amount);
        $this->assertSame(2, $tenant->fresh()->unbilled_orders_count);
    }

    public function test_annual_payment_starts_and_extends_the_year(): void
    {
        $tenant = $this->tenant('annual-shop', 'annual');
        $billing = $this->billing();

        $this->assertTrue($tenant->fresh()->customerDataLocked(), 'no paid term yet');

        $invoice = $billing->recordAnnualPayment($tenant);
        $this->assertSame(MerchantInvoice::TYPE_ANNUAL, $invoice->type);
        $this->assertSame('8000.00', (string) $invoice->total);
        $this->assertSame(MerchantInvoice::STATUS_PAID, $invoice->status);

        $tenant = $tenant->fresh();
        $this->assertFalse($tenant->customerDataLocked());
        $firstEnd = $tenant->current_period_ends_at->copy();
        $this->assertEquals(now()->addYear()->toDateString(), $firstEnd->toDateString());

        // Completed orders cost nothing on the annual plan.
        $result = $billing->recordCompletedOrder($tenant, 'order:1', '#1001');
        $this->assertSame(0.0, $result['fee']);
        $this->assertSame(1, $tenant->fresh()->completed_orders_count);

        // Renewing extends by another year instead of restarting from today.
        $billing->recordAnnualPayment($tenant);
        $this->assertEquals($firstEnd->addYear()->toDateString(), $tenant->fresh()->current_period_ends_at->toDateString());
    }

    public function test_overdue_invoice_hides_customer_data_without_suspending_the_store(): void
    {
        $tenant = $this->tenant('late', 'invoice', ['setup_fee_paid_at' => now()]);
        $billing = $this->billing();

        $billing->recordCompletedOrder($tenant, 'order:1', '#1001');
        $invoice = $billing->issueAccruedInvoice($tenant, force: true);
        $this->assertNotNull($invoice);

        $invoice->update(['due_at' => now()->subDay()]);
        $this->artisan('billing:enforce')->assertSuccessful();

        $this->assertSame(MerchantInvoice::STATUS_OVERDUE, $invoice->fresh()->status);
        $this->assertSame(Tenant::STATUS_ACTIVE, $tenant->fresh()->status, 'store keeps running');
        $this->assertTrue($tenant->fresh()->customerDataLocked());

        $this->actingAs($this->admin)->post(self::BASE."/admin/invoices/{$invoice->id}/paid")->assertSessionHasNoErrors();

        $this->assertSame(MerchantInvoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertFalse($tenant->fresh()->customerDataLocked());
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.paid', 'tenant_id' => 'late']);
    }

    public function test_switching_to_invoice_plan_issues_the_setup_invoice(): void
    {
        $tenant = $this->tenant('switcher');

        $this->actingAs($this->admin)
            ->put(self::BASE.'/admin/tenants/switcher/plan', ['plan' => 'invoice'])
            ->assertSessionHasNoErrors();

        $invoice = MerchantInvoice::query()->where('tenant_id', 'switcher')->where('type', MerchantInvoice::TYPE_SETUP)->first();
        $this->assertNotNull($invoice);
        $this->assertSame('2000.00', (string) $invoice->total);
        // Within 2-day grace period, customer data is still visible.
        $this->assertFalse($tenant->fresh()->customerDataLocked());
        $invoice->update(['due_at' => now()->subMinute()]);
        $this->assertTrue($tenant->fresh()->customerDataLocked());

        $this->actingAs($this->admin)
            ->post(self::BASE.'/admin/tenants/switcher/setup-fee-paid')
            ->assertSessionHasNoErrors();

        $this->assertSame(MerchantInvoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertNotNull($tenant->fresh()->setup_fee_paid_at);
        $this->assertFalse($tenant->fresh()->customerDataLocked());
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
            'billing_mode' => 'free',
            'order_fee' => 0,
            'discount_percent' => 0,
            'setup_fee' => 0,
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
