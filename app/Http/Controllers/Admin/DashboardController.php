<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MerchantInvoice;
use App\Models\Plan;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $tenants = Tenant::query()->get(['id', 'name', 'plan', 'status', 'billing_cycle', 'created_at', 'cancelled_at', 'data']);
        $plans = Plan::query()->ordered()->get()->keyBy('key');

        $billable = $tenants->where('status', Tenant::STATUS_ACTIVE)->reject(fn (Tenant $t) => $t->isDemo());
        // Only the annual plan is a recurring subscription; prepaid/invoice revenue
        // is usage-based and shows up in collected_month / open_amount instead.
        $mrr = $billable->sum(function (Tenant $t) use ($plans) {
            $plan = $plans->get($t->plan ?: 'free');
            if (! $plan || $plan->billingMode() !== 'annual') {
                return 0;
            }

            return (float) ($plan->price_yearly ?? 0) / 12;
        });

        $days = collect(range(29, 0))->map(fn ($i) => CarbonImmutable::today()->subDays($i));
        $signups = $days->map(fn (CarbonImmutable $d) => [
            'label' => $d->format('d/m'),
            'full' => $d->translatedFormat('j F'),
            'a' => $tenants->filter(fn (Tenant $t) => $t->created_at?->isSameDay($d))->count(),
            'b' => $tenants->filter(fn (Tenant $t) => $t->cancelled_at?->isSameDay($d))->count(),
        ])->values();

        $open = MerchantInvoice::query()->whereIn('status', [MerchantInvoice::STATUS_ISSUED, MerchantInvoice::STATUS_OVERDUE, MerchantInvoice::STATUS_REVIEW]);

        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'tenants' => $tenants->count(),
                'active' => $tenants->where('status', Tenant::STATUS_ACTIVE)->count(),
                'suspended' => $tenants->where('status', Tenant::STATUS_SUSPENDED)->count(),
                'cancelled' => $tenants->where('status', Tenant::STATUS_CANCELLED)->count(),
                'new_month' => $tenants->filter(fn (Tenant $t) => $t->created_at?->gte(now()->startOfMonth()))->count(),
                'paid_share' => $billable->count() ? round($billable->filter(fn (Tenant $t) => ($plans->get($t->plan ?: 'free')?->billingMode() ?? 'free') !== 'free')->count() / $billable->count() * 100) : 0,
                'mrr' => round($mrr, 2),
                'open_amount' => round((float) (clone $open)->sum('total'), 2),
                'overdue' => MerchantInvoice::query()->where('status', MerchantInvoice::STATUS_OVERDUE)->count(),
                'collected_month' => round((float) MerchantInvoice::query()->where('status', MerchantInvoice::STATUS_PAID)->where('paid_at', '>=', now()->startOfMonth())->sum('total'), 2),
                'currency' => config('plans.billing.currency', 'EGP'),
            ],
            'charts' => [
                'signups' => $signups,
                'plans' => $plans->map(fn (Plan $p) => [
                    'label' => $p->name,
                    'value' => $tenants->where('plan', $p->key)->where('status', '!=', Tenant::STATUS_CANCELLED)->count(),
                ])->values(),
                'statuses' => [
                    'active' => $tenants->where('status', Tenant::STATUS_ACTIVE)->count(),
                    'suspended' => $tenants->where('status', Tenant::STATUS_SUSPENDED)->count(),
                    'cancelled' => $tenants->where('status', Tenant::STATUS_CANCELLED)->count(),
                ],
            ],
            'recentTenants' => $tenants->sortByDesc('created_at')->take(6)->map(fn (Tenant $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'plan' => $t->plan,
                'status' => $t->status,
                'created_at' => $t->created_at?->toIso8601String(),
            ])->values(),
            'recentAudit' => AuditLog::query()->with('user:id,name')->latest('id')->limit(8)->get()->map(fn (AuditLog $l) => AuditLogController::present($l)),
            'statusLabels' => Tenant::STATUS_LABELS,
        ]);
    }
}
