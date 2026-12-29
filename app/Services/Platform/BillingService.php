<?php

namespace App\Services\Platform;

use App\Models\AuditLog;
use App\Models\MerchantInvoice;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\WalletTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Per-completed-order platform billing:
 *  - free:    lifetime cap on completed orders (enforced at checkout)
 *  - prepaid: order fee debited from the wallet balance
 *  - invoice: setup fee once, then fees accrue until they reach the invoice threshold
 *  - annual:  flat yearly subscription, no per-order fee
 *
 * Unpaid invoices no longer suspend the store: the store keeps running and
 * customer data stays hidden until the balance/invoice/term is settled.
 */
class BillingService
{
    private function central(): string
    {
        return (string) config('tenancy.database.central_connection', 'central');
    }

    /** Only platform admins live in the central users table; tenantDB user ids would collide. */
    private function adminUserId(): ?int
    {
        $user = request()?->user();

        return $user && (($user->role ?? null) === 'super_admin') ? (int) $user->getKey() : null;
    }

    private function graceDays(): int
    {
        return (int) config('plans.billing.grace_days', 14);
    }

    /**
     * Charges (or counts) one completed order for a store. Idempotent per order
     * reference: a second call for the same order does nothing.
     *
     * @return array{charged: bool, fee: float, invoice: ?MerchantInvoice}
     */
    public function recordCompletedOrder(Tenant $tenant, string $reference, ?string $orderNumber = null): array
    {
        if ($tenant->isDemo() || $tenant->status === Tenant::STATUS_CANCELLED) {
            return ['charged' => false, 'fee' => 0.0, 'invoice' => null];
        }

        return DB::connection($this->central())->transaction(function () use ($tenant, $reference, $orderNumber) {
            /** @var Tenant $locked */
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            $already = WalletTransaction::query()
                ->where('tenant_id', $locked->id)
                ->where('type', WalletTransaction::TYPE_ORDER_FEE)
                ->where('reference', $reference)
                ->exists();

            if ($already) {
                return ['charged' => false, 'fee' => 0.0, 'invoice' => null];
            }

            $plan = Plan::resolve($locked->plan);
            $mode = (string) ($plan['billing_mode'] ?? 'free');
            $fee = round((float) ($plan['effective_order_fee'] ?? 0), 2);
            $invoice = null;

            $locked->completed_orders_count = (int) ($locked->completed_orders_count ?? 0) + 1;

            $amount = 0.0;
            $balanceAfter = null;

            if ($mode === 'prepaid') {
                $locked->wallet_balance = round((float) ($locked->wallet_balance ?? 0) - $fee, 2);
                $amount = -$fee;
                $balanceAfter = (float) $locked->wallet_balance;
            } elseif ($mode === 'invoice') {
                $locked->unbilled_amount = round((float) ($locked->unbilled_amount ?? 0) + $fee, 2);
                $locked->unbilled_orders_count = (int) ($locked->unbilled_orders_count ?? 0) + 1;
                $locked->unbilled_since ??= now();
                $amount = $fee;
            } elseif ($mode === 'free') {
                $maxFree = $plan['max_completed_orders'] ?? null;
                if ($maxFree !== null && $locked->completed_orders_count >= (int) $maxFree) {
                    $locked->plan = 'prepaid';
                }
            }

            $locked->save();

            WalletTransaction::create([
                'tenant_id' => $locked->id,
                'type' => WalletTransaction::TYPE_ORDER_FEE,
                'amount' => $amount,
                'balance_after' => $balanceAfter,
                'reference' => $reference,
                'note' => $orderNumber ? "طلب {$orderNumber}" : null,
                'user_id' => $this->adminUserId(),
            ]);

            $threshold = $plan['invoice_threshold'] ?? null;
            if ($mode === 'invoice' && $threshold !== null && (float) $locked->unbilled_amount >= (float) $threshold) {
                $invoice = $this->createAccruedInvoiceLocked($locked, $plan);
            }

            return ['charged' => true, 'fee' => $fee, 'invoice' => $invoice];
        });
    }

    /**
     * Reverses a completed-order charge (delivered order refunded/cancelled).
     * For the invoice plan a restated amount becomes a credit against future accruals.
     */
    public function reverseCompletedOrder(Tenant $tenant, string $reference, ?float $fee = null, ?string $orderNumber = null): bool
    {
        if ($tenant->isDemo()) {
            return false;
        }

        return DB::connection($this->central())->transaction(function () use ($tenant, $reference, $fee, $orderNumber) {
            /** @var Tenant $locked */
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            $already = WalletTransaction::query()
                ->where('tenant_id', $locked->id)
                ->where('type', WalletTransaction::TYPE_ORDER_FEE_REFUND)
                ->where('reference', $reference)
                ->exists();

            if ($already) {
                return false;
            }

            $charge = WalletTransaction::query()
                ->where('tenant_id', $locked->id)
                ->where('type', WalletTransaction::TYPE_ORDER_FEE)
                ->where('reference', $reference)
                ->first();

            $plan = Plan::resolve($locked->plan);
            $mode = (string) ($plan['billing_mode'] ?? 'free');
            $amount = $fee ?? ($charge ? abs((float) $charge->amount) : (float) ($plan['effective_order_fee'] ?? 0));
            $amount = round($amount, 2);

            $locked->completed_orders_count = max(0, (int) ($locked->completed_orders_count ?? 0) - 1);

            $txnAmount = 0.0;
            $balanceAfter = null;

            if ($mode === 'prepaid') {
                $locked->wallet_balance = round((float) ($locked->wallet_balance ?? 0) + $amount, 2);
                $txnAmount = $amount;
                $balanceAfter = (float) $locked->wallet_balance;
            } elseif ($mode === 'invoice') {
                $locked->unbilled_amount = round((float) ($locked->unbilled_amount ?? 0) - $amount, 2);
                $locked->unbilled_orders_count = (int) ($locked->unbilled_orders_count ?? 0);
                if ($locked->unbilled_orders_count <= 1 && (float) $locked->unbilled_amount <= 0) {
                    $locked->unbilled_orders_count = 0;
                    if ((float) $locked->unbilled_amount === 0.0) {
                        $locked->unbilled_since = null;
                    }
                } else {
                    $locked->unbilled_orders_count = max(0, $locked->unbilled_orders_count - 1);
                }
                $txnAmount = -$amount;
            }

            $locked->save();

            WalletTransaction::create([
                'tenant_id' => $locked->id,
                'type' => WalletTransaction::TYPE_ORDER_FEE_REFUND,
                'amount' => $txnAmount,
                'balance_after' => $balanceAfter,
                'reference' => $reference,
                'note' => $orderNumber ? "استرداد رسوم الطلب {$orderNumber}" : 'استرداد رسوم طلب',
                'user_id' => $this->adminUserId(),
            ]);

            return true;
        });
    }

    /** Records money received into a prepaid wallet (admin, after an offline transfer). */
    public function topUpWallet(Tenant $tenant, float $amount, ?string $note = null, string $type = WalletTransaction::TYPE_TOPUP): WalletTransaction
    {
        if ($amount === 0.0) {
            throw ValidationException::withMessages(['amount' => 'المبلغ لا يمكن أن يكون صفرًا.']);
        }

        return DB::connection($this->central())->transaction(function () use ($tenant, $amount, $note, $type) {
            /** @var Tenant $locked */
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            $locked->wallet_balance = round((float) ($locked->wallet_balance ?? 0) + $amount, 2);
            if ($amount > 0 && ($locked->plan === 'free' || ! $locked->plan)) {
                $locked->plan = 'prepaid';
            }
            $locked->save();

            $txn = WalletTransaction::create([
                'tenant_id' => $locked->id,
                'type' => $type,
                'amount' => round($amount, 2),
                'balance_after' => (float) $locked->wallet_balance,
                'note' => $note,
                'user_id' => $this->adminUserId(),
            ]);

            AuditLog::record(
                $type === WalletTransaction::TYPE_TOPUP ? 'wallet.topup' : 'wallet.adjustment',
                ($type === WalletTransaction::TYPE_TOPUP ? 'سند قبض ' : 'تسوية رصيد ').round($amount, 2)." للمتجر {$locked->name}",
                $locked->id,
                ['amount' => round($amount, 2), 'balance_after' => (float) $locked->wallet_balance, 'note' => $note],
            );

            if ($amount > 0) {
                $this->settleOpenInvoicesFromWalletLocked($locked);
            }

            return $txn;
        });
    }

    /** Creates the open setup-fee invoice when a store moves to the invoice plan (if not already paid). */
    public function ensureSetupInvoice(Tenant $tenant): ?MerchantInvoice
    {
        $plan = Plan::resolve($tenant->plan);
        $fee = round((float) ($plan['setup_fee'] ?? 0), 2);

        if ($fee <= 0 || $tenant->setup_fee_paid_at || $tenant->isDemo()) {
            return null;
        }

        return DB::connection($this->central())->transaction(function () use ($tenant, $plan, $fee) {
            /** @var Tenant $locked */
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            if ($locked->setup_fee_paid_at) {
                return null;
            }

            $open = MerchantInvoice::query()
                ->where('tenant_id', $locked->id)
                ->where('type', MerchantInvoice::TYPE_SETUP)
                ->whereIn('status', [MerchantInvoice::STATUS_ISSUED, MerchantInvoice::STATUS_REVIEW, MerchantInvoice::STATUS_OVERDUE])
                ->first();

            if ($open) {
                return $open;
            }

            $invoice = $this->createInvoice($locked, $plan, MerchantInvoice::TYPE_SETUP, [
                'setup_amount' => $fee,
                'total' => $fee,
                'status' => MerchantInvoice::STATUS_ISSUED,
            ]);

            AuditLog::record('invoice.issued', "إصدار فاتورة رسوم الاشتراك الأولى {$invoice->number}", $locked->id, ['total' => $fee]);

            return $invoice;
        });
    }

    /** Records receiving the one-time setup fee (admin, after an offline transfer). */
    public function recordSetupFeePaid(Tenant $tenant): MerchantInvoice
    {
        $plan = Plan::resolve($tenant->plan);
        $fee = round((float) ($plan['setup_fee'] ?? 0), 2);

        if ($fee <= 0) {
            throw ValidationException::withMessages(['plan' => 'هذه الباقة بدون رسوم اشتراك أولى.']);
        }

        return DB::connection($this->central())->transaction(function () use ($tenant, $plan, $fee) {
            /** @var Tenant $locked */
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            $existing = MerchantInvoice::query()
                ->where('tenant_id', $locked->id)
                ->where('type', MerchantInvoice::TYPE_SETUP)
                ->where('status', MerchantInvoice::STATUS_PAID)
                ->latest('id')
                ->first();

            if ($existing && $locked->setup_fee_paid_at) {
                return $existing;
            }

            $open = MerchantInvoice::query()
                ->where('tenant_id', $locked->id)
                ->where('type', MerchantInvoice::TYPE_SETUP)
                ->whereIn('status', [MerchantInvoice::STATUS_ISSUED, MerchantInvoice::STATUS_REVIEW, MerchantInvoice::STATUS_OVERDUE])
                ->first();

            if ($open) {
                $open->update([
                    'status' => MerchantInvoice::STATUS_PAID,
                    'paid_at' => now(),
                    'setup_amount' => $fee,
                    'total' => $fee,
                ]);
                $invoice = $open->fresh();
            } else {
                $invoice = $this->createInvoice($locked, $plan, MerchantInvoice::TYPE_SETUP, [
                    'setup_amount' => $fee,
                    'total' => $fee,
                    'status' => MerchantInvoice::STATUS_PAID,
                    'paid_at' => now(),
                ]);
            }

            $locked->update(['setup_fee_paid_at' => now()]);

            AuditLog::record('billing.setup_paid', "تسجيل رسوم الاشتراك الأولى {$invoice->number} ({$fee})", $locked->id, ['invoice' => $invoice->number]);

            return $invoice;
        });
    }

    /** Records receiving an annual subscription payment and starts/extends the yearly term. */
    public function recordAnnualPayment(Tenant $tenant): MerchantInvoice
    {
        $plan = Plan::resolve($tenant->plan);
        $fee = isset($plan['price_yearly']) && $plan['price_yearly'] !== null ? (float) $plan['price_yearly'] : 0.0;

        if ($fee <= 0) {
            throw ValidationException::withMessages(['plan' => 'هذه الباقة بدون سعر سنوي.']);
        }

        return DB::connection($this->central())->transaction(function () use ($tenant, $plan, $fee) {
            /** @var Tenant $locked */
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            $now = CarbonImmutable::now();
            $currentEnd = $locked->current_period_ends_at ? CarbonImmutable::parse($locked->current_period_ends_at) : null;
            $termStart = $currentEnd && $currentEnd->greaterThan($now) ? $currentEnd : $now;
            $termEnd = $termStart->addYear();

            $invoice = $this->createInvoice($locked, $plan, MerchantInvoice::TYPE_ANNUAL, [
                'subscription_amount' => $fee,
                'total' => $fee,
                'status' => MerchantInvoice::STATUS_PAID,
                'paid_at' => now(),
                'period_start' => $termStart->toDateString(),
                'period_end' => $termEnd->toDateString(),
            ]);

            $locked->update([
                'current_period_ends_at' => $termEnd,
                'billing_cycle' => 'yearly',
            ]);

            AuditLog::record('billing.annual_paid', "تسجيل اشتراك سنوي {$invoice->number} ({$fee}) حتى {$termEnd->format('Y-m-d')}", $locked->id, ['invoice' => $invoice->number]);

            return $invoice;
        });
    }

    /**
     * Issues a usage invoice from the accrued amount. Automatically only once the
     * plan threshold (4000) is reached; $force issues whatever has accrued (manual issue).
     */
    public function issueAccruedInvoice(Tenant $tenant, bool $force = false): ?MerchantInvoice
    {
        if ($tenant->isDemo() || $tenant->status === Tenant::STATUS_CANCELLED) {
            return null;
        }

        $plan = Plan::resolve($tenant->plan);

        if (($plan['billing_mode'] ?? null) !== 'invoice') {
            return null;
        }

        return DB::connection($this->central())->transaction(function () use ($tenant, $plan, $force) {
            /** @var Tenant $locked */
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            if ((float) ($locked->unbilled_amount ?? 0) <= 0) {
                return null;
            }

            $threshold = $plan['invoice_threshold'] ?? null;
            if (! $force && $threshold !== null && (float) $locked->unbilled_amount < (float) $threshold) {
                return null;
            }

            return $this->createAccruedInvoiceLocked($locked, $plan);
        });
    }

    /** Issues threshold-reached usage invoices for every invoice-plan store. Safe to re-run. */
    public function issueDueInvoices(): array
    {
        $result = ['issued' => 0, 'skipped' => 0, 'failed' => 0];

        Tenant::query()
            ->whereIn('status', [Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED])
            ->where('plan', 'invoice')
            ->orderBy('created_at')
            ->get()
            ->each(function (Tenant $tenant) use (&$result) {
                try {
                    $this->issueAccruedInvoice($tenant, force: true) ? $result['issued']++ : $result['skipped']++;
                } catch (Throwable $e) {
                    report($e);
                    $result['failed']++;
                }
            });

        if ($result['issued'] > 0) {
            AuditLog::record('invoice.issued', "إصدار {$result['issued']} فاتورة استخدام", null, $result);
        }

        return $result;
    }

    /** @deprecated kept for the scheduled command signature; delegates to issueDueInvoices(). */
    public function issueForMonth(?CarbonImmutable $month = null): array
    {
        return $this->issueDueInvoices();
    }

    /** @deprecated kept for compatibility; issues the accrued amount now. */
    public function invoiceFor(Tenant $tenant, CarbonImmutable $start, CarbonImmutable $end): ?MerchantInvoice
    {
        return $this->issueAccruedInvoice($tenant, force: true);
    }

    /** Review → issued, optionally with a manually adjusted total. */
    public function approve(MerchantInvoice $invoice, ?float $total = null): void
    {
        if ($invoice->status !== MerchantInvoice::STATUS_REVIEW) {
            throw ValidationException::withMessages(['invoice' => 'الفاتورة ليست بانتظار المراجعة.']);
        }

        $previous = (float) $invoice->total;
        $invoice->update([
            'status' => MerchantInvoice::STATUS_ISSUED,
            'total' => $total ?? $previous,
            'due_at' => now()->addDays($this->graceDays()),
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

        DB::connection($this->central())->transaction(function () use ($invoice) {
            $invoice->update(['status' => MerchantInvoice::STATUS_PAID, 'paid_at' => now()]);

            $tenant = $invoice->tenant;

            if ($tenant && $invoice->type === MerchantInvoice::TYPE_SETUP) {
                $tenant->update(['setup_fee_paid_at' => now()]);
            }

            if ($tenant && $invoice->type === MerchantInvoice::TYPE_ANNUAL) {
                $nowEnd = CarbonImmutable::now();
                $currentEnd = $tenant->current_period_ends_at ? CarbonImmutable::parse($tenant->current_period_ends_at) : null;
                $termEnd = ($currentEnd && $currentEnd->greaterThan($nowEnd) ? $currentEnd : $nowEnd)->addYear();
                $tenant->update(['current_period_ends_at' => $termEnd, 'billing_cycle' => 'yearly']);
            }

            AuditLog::record('invoice.paid', "تسجيل سداد الفاتورة {$invoice->number} ({$invoice->total})", $invoice->tenant_id);
        });
    }

    public function void(MerchantInvoice $invoice, ?string $reason = null): void
    {
        if (! $invoice->isOpen()) {
            throw ValidationException::withMessages(['invoice' => 'لا يمكن إلغاء هذه الفاتورة.']);
        }

        DB::connection($this->central())->transaction(function () use ($invoice, $reason) {
            $invoice->update([
                'status' => MerchantInvoice::STATUS_VOID,
                'note' => trim(($invoice->note ? $invoice->note."\n" : '').'ملغاة'.($reason ? ": {$reason}" : '')),
            ]);

            // A voided usage invoice returns its amount to the unbilled accrual.
            if ($invoice->type === MerchantInvoice::TYPE_USAGE && $invoice->tenant) {
                $tenant = Tenant::query()->lockForUpdate()->find($invoice->tenant->id);
                if ($tenant) {
                    $amount = (float) ($invoice->usage_amount ?? 0) ?: (float) $invoice->total;
                    $tenant->unbilled_amount = round((float) ($tenant->unbilled_amount ?? 0) + $amount, 2);
                    $tenant->unbilled_orders_count = (int) ($tenant->unbilled_orders_count ?? 0) + (int) $invoice->orders_count;
                    $tenant->unbilled_since ??= $invoice->period_start ? CarbonImmutable::parse($invoice->period_start) : now();
                    $tenant->save();
                }
            }

            AuditLog::record('invoice.voided', "إلغاء الفاتورة {$invoice->number}".($reason ? " — {$reason}" : ''), $invoice->tenant_id);
        });
    }

    /** Marks past-due invoices overdue. Stores are NOT suspended; customer data stays hidden while open. */
    public function enforceOverdue(): int
    {
        $marked = 0;

        MerchantInvoice::query()
            ->where('status', MerchantInvoice::STATUS_ISSUED)
            ->where('due_at', '<', now())
            ->with('tenant')
            ->get()
            ->each(function (MerchantInvoice $invoice) use (&$marked) {
                $invoice->update(['status' => MerchantInvoice::STATUS_OVERDUE]);
                AuditLog::record('invoice.overdue', "الفاتورة {$invoice->number} تجاوزت موعد السداد", $invoice->tenant_id);
                $marked++;
            });

        return $marked;
    }

    /** @param array<string, mixed> $plan */
    private function createAccruedInvoiceLocked(Tenant $tenant, array $plan): MerchantInvoice
    {
        $amount = round((float) ($tenant->unbilled_amount ?? 0), 2);
        $orders = (int) ($tenant->unbilled_orders_count ?? 0);
        $since = $tenant->unbilled_since ? CarbonImmutable::parse($tenant->unbilled_since) : CarbonImmutable::now();

        $invoice = $this->createInvoice($tenant, $plan, MerchantInvoice::TYPE_USAGE, [
            'usage_amount' => $amount,
            'commission_amount' => $amount,
            'order_fee' => (float) ($plan['effective_order_fee'] ?? 0),
            'orders_count' => $orders,
            'total' => $amount,
            'status' => MerchantInvoice::STATUS_ISSUED,
            'period_start' => $since->toDateString(),
            'period_end' => CarbonImmutable::now()->toDateString(),
        ]);

        $tenant->unbilled_amount = 0;
        $tenant->unbilled_orders_count = 0;
        $tenant->unbilled_since = null;
        $tenant->save();

        AuditLog::record('invoice.issued', "إصدار فاتورة استخدام {$invoice->number} ({$amount})", $tenant->id, [
            'orders_count' => $orders,
        ]);

        $this->settleOpenInvoicesFromWalletLocked($tenant);

        return $invoice->fresh();
    }

    /**
     * Deducts from the tenant's wallet balance to settle open/overdue invoices
     * (oldest first). Immediately unlocks blurred orders once all overdue invoices are paid.
     */
    private function settleOpenInvoicesFromWalletLocked(Tenant $tenant): int
    {
        $settled = 0;

        $open = MerchantInvoice::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('status', [MerchantInvoice::STATUS_ISSUED, MerchantInvoice::STATUS_OVERDUE])
            ->orderBy('id')
            ->get();

        foreach ($open as $invoice) {
            $due = round((float) $invoice->total, 2);
            $balance = round((float) ($tenant->wallet_balance ?? 0), 2);

            if ($due <= 0 || $balance < $due) {
                continue;
            }

            $tenant->wallet_balance = round($balance - $due, 2);
            $tenant->save();

            $invoice->update([
                'status' => MerchantInvoice::STATUS_PAID,
                'paid_at' => now(),
            ]);

            WalletTransaction::create([
                'tenant_id' => $tenant->id,
                'type' => WalletTransaction::TYPE_ORDER_FEE,
                'amount' => -$due,
                'balance_after' => (float) $tenant->wallet_balance,
                'reference' => "invoice:{$invoice->number}",
                'note' => "سداد فاتورة {$invoice->number} من الرصيد",
                'user_id' => $this->adminUserId(),
            ]);

            AuditLog::record('invoice.paid', "سداد الفاتورة {$invoice->number} تلقائيًا من الرصيد ({$due})", $tenant->id, [
                'invoice' => $invoice->number,
                'balance_after' => (float) $tenant->wallet_balance,
            ]);

            $settled++;
        }

        return $settled;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>  $overrides
     */
    private function createInvoice(Tenant $tenant, array $plan, string $type, array $overrides = []): MerchantInvoice
    {
        $today = CarbonImmutable::now();

        $invoice = MerchantInvoice::create(array_merge([
            'tenant_id' => $tenant->id,
            'tenant_name' => $tenant->name,
            'period_start' => $today->toDateString(),
            'period_end' => $today->toDateString(),
            'plan_key' => $tenant->plan ?: 'free',
            'plan_name' => $plan['name'] ?? $tenant->plan,
            'billing_cycle' => $tenant->billing_cycle ?: (($plan['billing_mode'] ?? null) === 'annual' ? 'yearly' : 'monthly'),
            'type' => $type,
            'subscription_amount' => 0,
            'setup_amount' => 0,
            'usage_amount' => 0,
            'order_fee' => null,
            'store_currency' => config('plans.billing.currency', 'EGP'),
            'gmv' => 0,
            'orders_count' => 0,
            'commission_rate' => 0,
            'commission_amount' => 0,
            'total' => 0,
            'status' => MerchantInvoice::STATUS_ISSUED,
            'issued_at' => now(),
            'due_at' => now()->addDays($this->graceDays()),
        ], $overrides));

        $invoice->update(['number' => sprintf('INV-%s-%05d', $today->format('Ym'), $invoice->id)]);

        return $invoice->fresh();
    }
}
