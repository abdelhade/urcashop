<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MerchantInvoice;
use App\Services\Platform\BillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** FR-PLT-09/11 */
class InvoiceController extends Controller
{
    public function __construct(private BillingService $billing) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));

        $invoices = MerchantInvoice::query()
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('number', 'like', "%{$search}%")
                ->orWhere('tenant_id', 'like', "%{$search}%")
                ->orWhere('tenant_name', 'like', "%{$search}%")))
            ->latest('period_start')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (MerchantInvoice $i) => self::present($i));

        $sum = fn (array $statuses) => round((float) MerchantInvoice::query()->whereIn('status', $statuses)->sum('total'), 2);

        return Inertia::render('Admin/Invoices/Index', [
            'invoices' => Inertia::scroll($invoices),
            'filters' => ['status' => $status, 'search' => $search],
            'statusLabels' => MerchantInvoice::STATUS_LABELS,
            'statusCounts' => MerchantInvoice::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'totals' => [
                'open' => $sum([MerchantInvoice::STATUS_ISSUED, MerchantInvoice::STATUS_REVIEW]),
                'overdue' => $sum([MerchantInvoice::STATUS_OVERDUE]),
                'paid' => $sum([MerchantInvoice::STATUS_PAID]),
            ],
            'defaultMonth' => now()->subMonthNoOverflow()->format('Y-m'),
            'currency' => config('plans.billing.currency', 'EGP'),
            'graceDays' => (int) config('plans.billing.grace_days', 14),
        ]);
    }

    /** Issues usage invoices for invoice-plan stores whose accrual reached the threshold. */
    public function issue(Request $request): RedirectResponse
    {
        $result = $this->billing->issueDueInvoices();

        $message = "تم إصدار {$result['issued']} فاتورة استخدام، وتخطي {$result['skipped']} متجر (المستحق أقل من الحد أو لا يوجد مستحق).";

        return back()->with($result['failed'] ? 'error' : 'success', $message.($result['failed'] ? " تعذر إصدار {$result['failed']} متجر؛ راجع السجلات." : ''));
    }

    public function approve(Request $request, MerchantInvoice $invoice): RedirectResponse
    {
        $data = $request->validate(['total' => ['nullable', 'numeric', 'min:0', 'max:99999999']]);
        $this->billing->approve($invoice, isset($data['total']) ? (float) $data['total'] : null);

        return back()->with('success', "تم اعتماد الفاتورة {$invoice->number}.");
    }

    public function markPaid(MerchantInvoice $invoice): RedirectResponse
    {
        $this->billing->markPaid($invoice);

        return back()->with('success', "تم تسجيل سداد الفاتورة {$invoice->number}.");
    }

    public function void(Request $request, MerchantInvoice $invoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $this->billing->void($invoice, $data['reason'] ?? null);

        return back()->with('success', "تم إلغاء الفاتورة {$invoice->number}.");
    }

    /** @return array<string, mixed> */
    public static function present(MerchantInvoice $i): array
    {
        return [
            'id' => $i->id,
            'number' => $i->number,
            'tenant_id' => $i->tenant_id,
            'tenant_name' => $i->tenant_name,
            'period' => $i->period_start?->format('Y-m'),
            'period_start' => $i->period_start?->toDateString(),
            'period_end' => $i->period_end?->toDateString(),
            'plan_name' => $i->plan_name,
            'billing_cycle' => $i->billing_cycle,
            'type' => $i->type ?: MerchantInvoice::TYPE_USAGE,
            'type_label' => $i->typeLabel(),
            'subscription_amount' => $i->subscription_amount,
            'setup_amount' => $i->setup_amount,
            'usage_amount' => $i->usage_amount,
            'order_fee' => $i->order_fee,
            'store_currency' => $i->store_currency,
            'gmv' => $i->gmv,
            'orders_count' => $i->orders_count,
            'commission_rate' => $i->commission_rate,
            'commission_amount' => $i->usage_amount ?: $i->commission_amount,
            'total' => $i->total,
            'status' => $i->status,
            'status_label' => MerchantInvoice::STATUS_LABELS[$i->status] ?? $i->status,
            'note' => $i->note,
            'issued_at' => $i->issued_at?->toIso8601String(),
            'due_at' => $i->due_at?->toIso8601String(),
            'paid_at' => $i->paid_at?->toIso8601String(),
        ];
    }
}
