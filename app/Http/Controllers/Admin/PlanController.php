<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** FR-PLT-07 */
class PlanController extends Controller
{
    public function index(): Response
    {
        $usage = Tenant::query()
            ->where('status', '!=', Tenant::STATUS_CANCELLED)
            ->selectRaw('plan, count(*) as c')
            ->groupBy('plan')
            ->pluck('c', 'plan');

        return Inertia::render('Admin/Plans/Index', [
            'plans' => Plan::query()->ordered()->get()->map(fn (Plan $p) => [
                ...$p->only(['id', 'key', 'name', 'billing_mode', 'price_monthly', 'price_yearly', 'commission_rate', 'order_fee', 'discount_rate', 'setup_fee', 'invoice_threshold', 'max_completed_orders', 'max_products', 'max_staff', 'is_active', 'is_public', 'sort_order']),
                'billing_mode' => $p->billingMode(),
                'features' => (object) ($p->features ?? []),
                'tenants_count' => (int) ($usage[$p->key] ?? 0),
            ]),
            'billingModes' => [
                'free' => 'مجانية (حد طلبات تامة)',
                'prepaid' => 'دفع مسبق (رصيد)',
                'invoice' => 'فوترة (استخدام ثم فاتورة)',
                'annual' => 'اشتراك سنوي مفتوح',
            ],
            'featureLabels' => config('plans.feature_labels'),
            'enforcedFeatures' => ['payment_gateways'],
            'currency' => config('plans.billing.currency', 'EGP'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = Plan::create($this->validated($request));

        AuditLog::record('plan.created', "إنشاء باقة {$plan->name}", null, ['plan' => $plan->key]);

        return back()->with('success', "تمت إضافة الباقة {$plan->name}.");
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $before = $plan->toLimits();
        $plan->update($this->validated($request, $plan));

        AuditLog::record('plan.updated', "تعديل باقة {$plan->name}", null, [
            'plan' => $plan->key,
            'before' => $before,
            'after' => $plan->toLimits(),
        ]);

        return back()->with('success', "تم حفظ الباقة {$plan->name}. الحدود الجديدة تُطبق فورًا على كل متاجرها.");
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        if (Tenant::query()->where('plan', $plan->key)->exists()) {
            return back()->with('error', 'لا يمكن حذف باقة عليها متاجر؛ انقل المتاجر أولًا أو أوقف الباقة.');
        }

        if ($plan->key === 'free') {
            return back()->with('error', 'الباقة المجانية هي الافتراضية للمتاجر الجديدة ولا يمكن حذفها.');
        }

        $plan->delete();
        AuditLog::record('plan.deleted', "حذف باقة {$plan->name}", null, ['plan' => $plan->key]);

        return back()->with('success', 'تم حذف الباقة.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Plan $plan = null): array
    {
        $features = array_keys(config('plans.feature_labels', []));

        $data = $request->validate([
            'key' => $plan
                ? ['prohibited']
                : ['required', 'string', 'max:30', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique(Plan::class, 'key')],
            'name' => ['required', 'string', 'max:120'],
            'billing_mode' => ['required', Rule::in(Plan::MODES)],
            'price_monthly' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'price_yearly' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'order_fee' => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'setup_fee' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'invoice_threshold' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'max_completed_orders' => ['nullable', 'integer', 'min:1'],
            'max_products' => ['nullable', 'integer', 'min:1'],
            'max_staff' => ['nullable', 'integer', 'min:1'],
            'features' => ['array'],
            'features.*' => ['boolean'],
            'is_active' => ['boolean'],
            'is_public' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'key.regex' => 'المعرّف أحرف إنجليزية صغيرة وأرقام و _ ويبدأ بحرف.',
            'key.unique' => 'يوجد باقة بنفس المعرّف.',
            'key.prohibited' => 'لا يمكن تغيير معرّف الباقة بعد إنشائها.',
        ]);

        if ($plan?->key === 'free' && ! ($data['is_active'] ?? true)) {
            throw ValidationException::withMessages(['is_active' => 'لا يمكن إيقاف الباقة المجانية؛ هي الافتراضية للمتاجر الجديدة.']);
        }

        // Legacy commission column is retired; billing is per completed order now.
        $data['commission_rate'] = 0;
        unset($data['commission_percent']);
        $data['discount_rate'] = round(((float) ($data['discount_percent'] ?? 0)) / 100, 4);
        unset($data['discount_percent']);
        $data['order_fee'] = (float) ($data['order_fee'] ?? 0);
        $data['setup_fee'] = (float) ($data['setup_fee'] ?? 0);
        $data['features'] = collect($features)->mapWithKeys(fn ($f) => [$f => (bool) ($data['features'][$f] ?? false)])->all();
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
