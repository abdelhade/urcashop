<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MerchantInvoice;
use App\Models\Plan;
use App\Models\Tenant;
use App\Services\Platform\TenantLifecycle;
use App\Services\Platform\TenantMetrics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** FR-PLT-05..08, 12 */
class TenantController extends Controller
{
    public function __construct(private TenantLifecycle $lifecycle) {}

    public function index(Request $request, TenantMetrics $metrics): Response
    {
        $status = (string) $request->query('status', '');
        $plan = (string) $request->query('plan', '');
        $search = trim((string) $request->query('search', ''));

        $tenants = Tenant::query()
            ->with('domains')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($plan !== '', fn ($q) => $q->where('plan', $plan))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('id', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhereHas('domains', fn ($d) => $d->where('domain', 'like', "%{$search}%"))))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Tenant $t) => $this->present($t) + ['owner_email' => $metrics->ownerEmail($t)]);

        $openByTenant = MerchantInvoice::query()
            ->whereIn('tenant_id', collect($tenants->items())->pluck('id'))
            ->whereIn('status', [MerchantInvoice::STATUS_ISSUED, MerchantInvoice::STATUS_OVERDUE, MerchantInvoice::STATUS_REVIEW])
            ->selectRaw('tenant_id, count(*) as c')
            ->groupBy('tenant_id')
            ->pluck('c', 'tenant_id');

        $tenants->through(fn (array $row) => ['open_invoices' => (int) ($openByTenant[$row['id']] ?? 0)] + $row);

        return Inertia::render('Admin/Tenants/Index', [
            'tenants' => Inertia::scroll($tenants),
            'filters' => ['status' => $status, 'plan' => $plan, 'search' => $search],
            'statusLabels' => Tenant::STATUS_LABELS,
            'plans' => Plan::query()->ordered()->pluck('name', 'key'),
            'statusCounts' => Tenant::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }

    public function show(Tenant $tenant, TenantMetrics $metrics): Response
    {
        $tenant->load('domains');

        return Inertia::render('Admin/Tenants/Show', [
            'tenant' => $this->present($tenant) + [
                'current_period_ends_at' => $tenant->current_period_ends_at?->toIso8601String(),
            ],
            'metrics' => $metrics->snapshot($tenant),
            'invoices' => $tenant->invoices()->latest('period_start')->limit(12)->get()->map(fn (MerchantInvoice $i) => InvoiceController::present($i)),
            'audit' => AuditLog::query()->where('tenant_id', $tenant->id)->with('user:id,name')->latest('id')->limit(15)->get()->map(fn (AuditLog $l) => AuditLogController::present($l)),
            'plans' => Plan::query()->ordered()->get()->map(fn (Plan $p) => [
                'key' => $p->key,
                'name' => $p->name,
                'is_active' => $p->is_active,
                'price_monthly' => $p->price_monthly,
                'price_yearly' => $p->price_yearly,
                'max_products' => $p->max_products,
            ]),
            'statusLabels' => Tenant::STATUS_LABELS,
            'suspendReasons' => Tenant::SUSPEND_REASONS,
            'billingCycles' => Tenant::BILLING_CYCLES,
            'retentionDays' => (int) config('plans.billing.retention_days', 30),
        ]);
    }

    public function suspend(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(Tenant::SUSPEND_REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->lifecycle->suspend($tenant, $data['reason'], $data['note'] ?? null);

        return back()->with('success', "تم إيقاف المتجر {$tenant->name}. زواره يرون الآن صفحة «المتجر غير متاح».");
    }

    public function activate(Tenant $tenant): RedirectResponse
    {
        $this->lifecycle->activate($tenant);

        return back()->with('success', "تم تفعيل المتجر {$tenant->name}.");
    }

    public function updatePlan(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists(Plan::class, 'key')],
            'billing_cycle' => ['required', Rule::in(array_keys(Tenant::BILLING_CYCLES))],
        ]);

        $plan = Plan::query()->where('key', $data['plan'])->firstOrFail();

        if (! $plan->is_active && $plan->key !== $tenant->plan) {
            throw ValidationException::withMessages(['plan' => 'هذه الباقة موقوفة ولا يمكن الاشتراك فيها.']);
        }

        $this->lifecycle->changePlan($tenant, $plan, $data['billing_cycle']);

        return back()->with('success', "تم تحويل المتجر إلى {$plan->name}.");
    }

    public function impersonate(Request $request, Tenant $tenant, TenantMetrics $metrics): HttpResponse
    {
        if ($tenant->status === Tenant::STATUS_CANCELLED) {
            return back()->with('error', 'لا يمكن الدخول إلى متجر ملغي؛ استعده أولًا.');
        }

        $domain = $tenant->primaryDomain();
        $ownerId = $domain ? $metrics->ownerId($tenant) : null;

        if (! $domain || ! $ownerId) {
            return back()->with('error', 'تعذر العثور على نطاق المتجر أو حساب المالك.');
        }

        // The marker lets the store dashboard show the "support session" banner.
        $token = tenancy()->impersonate($tenant, $ownerId, '/dashboard?support=1');

        AuditLog::record('tenant.impersonated', 'دخول إلى لوحة المتجر كمالك لأغراض الدعم', $tenant->id, ['owner_id' => $ownerId]);

        $port = $request->getPort();
        $portSuffix = ($port && ! in_array($port, [80, 443], true)) ? ":{$port}" : '';

        return Inertia::location("{$request->getScheme()}://{$domain}{$portSuffix}/impersonate/{$token->token}");
    }

    public function cancel(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'confirm' => ['required', 'string', Rule::in([$tenant->id])],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'confirm.in' => 'اكتب معرّف المتجر بالضبط للتأكيد.',
        ]);

        $this->lifecycle->cancel($tenant, $data['note'] ?? null);

        return back()->with('success', "تم إلغاء اشتراك {$tenant->name}. يمكن استعادته حتى {$tenant->purge_at?->format('Y-m-d')}.");
    }

    public function restore(Tenant $tenant): RedirectResponse
    {
        $this->lifecycle->restore($tenant);

        return back()->with('success', "تمت استعادة المتجر {$tenant->name}.");
    }

    /** @return array<string, mixed> */
    private function present(Tenant $tenant): array
    {
        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'domain' => $tenant->primaryDomain(),
            'plan' => $tenant->plan ?: 'free',
            'billing_cycle' => $tenant->billing_cycle ?: 'monthly',
            'status' => $tenant->status,
            'suspended_reason' => $tenant->suspended_reason,
            'is_demo' => $tenant->isDemo(),
            'created_at' => $tenant->created_at?->toIso8601String(),
            'cancelled_at' => $tenant->cancelled_at?->toIso8601String(),
            'purge_at' => $tenant->purge_at?->toIso8601String(),
        ];
    }
}
