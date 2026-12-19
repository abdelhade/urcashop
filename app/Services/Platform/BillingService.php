<?php

namespace App\Services\Platform;

use App\Models\AuditLog;
use App\Models\MerchantInvoice;
use App\Models\Plan;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/** FR-PLT-09/11: monthly invoice (plan fee + commission on delivered sales) and suspension when unpaid. */
class BillingService
{
    public function __construct(private TenantMetrics $metrics, private TenantLifecycle $lifecycle) {}

    /**
     * Issues one invoice per billable store for the given month. Safe to re-run: existing invoices are kept.
     *
     * @return array{issued: int, skipped: int, failed: int}
     */
    public function issueForMonth(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();
        $result = ['issued' => 0, 'skipped' => 0, 'failed' => 0];

        Tenant::query()
            ->whereIn('status', [Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED])
            ->where('created_at', '<=', $end)
            ->orderBy('created_at')
            ->get()
            ->each(function (Tenant $tenant) use ($start, $end, &$result) {
                try {
                    $this->invoiceFor($tenant, $start, $end) ? $result['issued']++ : $result['skipped']++;
                } catch (Throwable $e) {
                    report($e);
                    $result['failed']++;
                }
            });

        if ($result['issued'] > 0) {
            AuditLog::record('invoice.issued', "إصدار {$result['issued']} فاتورة عن {$start->format('Y-m')}", null, $result + ['period' => $start->format('Y-m')]);
        }

        return $result;
    }

    public function invoiceFor(Tenant $tenant, CarbonImmutable $start, CarbonImmutable $end): ?MerchantInvoice
    {
        if ($tenant->isDemo()) {
            return null;
        }

        if (MerchantInvoice::query()->where('tenant_id', $tenant->id)->whereDate('period_start', $start)->exists()) {
            return null;
        }

        $plan = Plan::query()->where('key', $tenant->plan ?: 'free')->first();
        $limits = Plan::resolve($tenant->plan);
        $cycle = $tenant->billing_cycle ?: 'monthly';
        $notes = [];

        [$subscription, $renewsUntil] = $this->subscriptionCharge($tenant, $plan, $cycle, $end);

        if ($plan && $plan->priceFor($cycle) === null) {
            $notes[] = 'سعر الباقة حسب الاتفاق؛ أدخل المبلغ يدويًا.';
        }

        $sales = $this->metrics->deliveredSales($tenant, $start, $end);
        $rate = (float) ($limits['commission_rate'] ?? 0);
        $commission = round($sales['gmv'] * $rate, 2);
        $platformCurrency = config('plans.billing.currency', 'EGP');

        if ($commission > 0 && $sales['currency'] !== $platformCurrency) {
            $notes[] = "العمولة محسوبة بعملة المتجر ({$sales['currency']}) وتحتاج تحويلًا إلى {$platformCurrency} قبل التحصيل.";
        }

        $total = round($subscription + $commission, 2);

        if ($total <= 0 && $notes === []) {
            return null;
        }

        return DB::connection(config('tenancy.database.central_connection'))->transaction(function () use (
            $tenant, $start, $end, $limits, $cycle, $subscription, $sales, $rate, $commission, $total, $notes, $renewsUntil
        ) {
            $invoice = MerchantInvoice::create([
                'tenant_id' => $tenant->id,
                'tenant_name' => $tenant->name,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'plan_key' => $tenant->plan ?: 'free',
                'plan_name' => $limits['name'] ?? $tenant->plan,
                'billing_cycle' => $cycle,
                'subscription_amount' => $subscription,
                'store_currency' => $sales['currency'],
                'gmv' => $sales['gmv'],
                'orders_count' => $sales['orders'],
                'commission_rate' => $rate,
                'commission_amount' => $commission,
                'total' => $total,
                'status' => $notes ? MerchantInvoice::STATUS_REVIEW : MerchantInvoice::STATUS_ISSUED,
                'note' => $notes ? implode("\n", $notes) : null,
                'issued_at' => now(),
                'due_at' => now()->addDays((int) config('plans.billing.grace_days', 14)),
            ]);

            $invoice->update(['number' => sprintf('INV-%s-%05d', $start->format('Ym'), $invoice->id)]);

            if ($renewsUntil) {
                $tenant->update(['current_period_ends_at' => $renewsUntil]);
            }

            return $invoice;
        });
    }

    /** Review → issued, optionally with a manually adjusted total (e.g. negotiated Enterprise price, FX conversion). */
    public function approve(MerchantInvoice $invoice, ?float $total = null): void
    {
        if ($invoice->status !== MerchantInvoice::STATUS_REVIEW) {
            throw ValidationException::withMessages(['invoice' => 'الفاتورة ليست بانتظار المراجعة.']);
        }

        $previous = (float) $invoice->total;
        $invoice->update([
            'status' => MerchantInvoice::STATUS_ISSUED,
            'total' => $total ?? $previous,
            'due_at' => now()->addDays((int) config('plans.billing.grace_days', 14)),
        ]);

        AuditLog::record('invoice.issued', "اعتماد الفاتورة {$invoice->number} بإجمالي {$invoice->total}", $invoice->tenant_id, [
            'previous_total' => $previous,
            'total' => (float) $invoice->total,
        ]);
    }

    public function markPaid(MerchantInvoice $invoice): void
    {
        if (! $invoice->isOpen()) {
            throw ValidationException::withMessages(['invoice' => 'لا يمكن تسجيل سداد هذه الفاتورة.']);
        }

        $invoice->update(['status' => MerchantInvoice::STATUS_PAID, 'paid_at' => now()]);
        AuditLog::record('invoice.paid', "تسجيل سداد الفاتورة {$invoice->number} ({$invoice->total})", $invoice->tenant_id);

        $this->reactivateIfSettled($invoice->tenant);
    }

    public function void(MerchantInvoice $invoice, ?string $reason = null): void
    {
        if (! $invoice->isOpen()) {
            throw ValidationException::withMessages(['invoice' => 'لا يمكن إلغاء هذه الفاتورة.']);
        }

        $invoice->update([
            'status' => MerchantInvoice::STATUS_VOID,
            'note' => trim(($invoice->note ? $invoice->note."\n" : '').'ملغاة'.($reason ? ": {$reason}" : '')),
        ]);
        AuditLog::record('invoice.voided', "إلغاء الفاتورة {$invoice->number}".($reason ? " — {$reason}" : ''), $invoice->tenant_id);

        $this->reactivateIfSettled($invoice->tenant);
    }

    /** Marks past-due invoices overdue and suspends their stores. Returns the number of stores suspended. */
    public function enforceOverdue(): int
    {
        $suspended = 0;

        MerchantInvoice::query()
            ->where('status', MerchantInvoice::STATUS_ISSUED)
            ->where('due_at', '<', now())
            ->with('tenant')
            ->get()
            ->each(function (MerchantInvoice $invoice) use (&$suspended) {
                $invoice->update(['status' => MerchantInvoice::STATUS_OVERDUE]);
                AuditLog::record('invoice.overdue', "الفاتورة {$invoice->number} تجاوزت موعد السداد", $invoice->tenant_id);

                $tenant = $invoice->tenant;
                if ($tenant && $tenant->status === Tenant::STATUS_ACTIVE) {
                    $this->lifecycle->suspend($tenant, 'unpaid_invoice', "الفاتورة {$invoice->number}");
                    $suspended++;
                }
            });

        return $suspended;
    }

    /**
     * @return array{0: float, 1: ?CarbonImmutable} charge for this period and the new yearly term end, if renewed
     */
    private function subscriptionCharge(Tenant $tenant, ?Plan $plan, string $cycle, CarbonImmutable $periodEnd): array
    {
        $price = (float) ($plan?->priceFor($cycle) ?? 0);

        if ($cycle !== 'yearly') {
            return [$price, null];
        }

        $termEnd = $tenant->current_period_ends_at ? CarbonImmutable::parse($tenant->current_period_ends_at) : null;

        // Yearly plans are charged once, when a new term starts within this period.
        if ($termEnd && $termEnd->greaterThan($periodEnd)) {
            return [0.0, null];
        }

        return [$price, ($termEnd ?? $periodEnd->startOfMonth())->addYear()];
    }

    private function reactivateIfSettled(?Tenant $tenant): void
    {
        if (! $tenant || $tenant->status !== Tenant::STATUS_SUSPENDED || $tenant->suspended_reason !== 'unpaid_invoice') {
            return;
        }

        $stillOverdue = $tenant->invoices()->where('status', MerchantInvoice::STATUS_OVERDUE)->exists();

        if (! $stillOverdue) {
            $this->lifecycle->activate($tenant);
        }
    }
}
