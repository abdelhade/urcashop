<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\MerchantInvoice;
use App\Models\Tenant;
use App\Models\WalletTransaction;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Illuminate\Support\Facades\Schema;

/** Merchant-facing view of the platform plan, wallet balance and invoices. */
class BillingController extends Controller
{
    public function index(): InertiaResponse
    {
        /** @var Tenant $tenant */
        $tenant = tenant();

        // Guarded so a not-yet-migrated central DB degrades to empty lists
        // instead of a 500 (wallet_transactions arrives with the billing migration).
        $central = Schema::connection((new MerchantInvoice)->getConnectionName());

        $invoices = $central->hasTable('merchant_invoices')
            ? MerchantInvoice::query()
                ->where('tenant_id', $tenant->id)
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (MerchantInvoice $i) => [
                    'id' => $i->id,
                    'number' => $i->number,
                    'type' => $i->type ?: MerchantInvoice::TYPE_USAGE,
                    'type_label' => $i->typeLabel(),
                    'period_start' => $i->period_start?->toDateString(),
                    'period_end' => $i->period_end?->toDateString(),
                    'subscription_amount' => $i->subscription_amount,
                    'setup_amount' => $i->setup_amount,
                    'usage_amount' => $i->usage_amount,
                    'orders_count' => $i->orders_count,
                    'order_fee' => $i->order_fee,
                    'total' => $i->total,
                    'status' => $i->status,
                    'status_label' => MerchantInvoice::STATUS_LABELS[$i->status] ?? $i->status,
                    'due_at' => $i->due_at?->toIso8601String(),
                    'paid_at' => $i->paid_at?->toIso8601String(),
                ])
            : collect();

        $transactions = $central->hasTable('wallet_transactions')
            ? WalletTransaction::query()
                ->where('tenant_id', $tenant->id)
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (WalletTransaction $t) => [
                    'id' => $t->id,
                    'type' => $t->type,
                    'type_label' => $t->typeLabel(),
                    'amount' => $t->amount,
                    'balance_after' => $t->balance_after,
                    'reference' => $t->reference,
                    'note' => $t->note,
                    'at' => $t->created_at?->toIso8601String(),
                ])
            : collect();

        return Inertia::render('Tenant/Dashboard/Billing/Index', [
            'billing' => $tenant->billingSummary(),
            'currency' => config('plans.billing.currency', 'EGP'),
            'invoices' => $invoices,
            'transactions' => $transactions,
        ]);
    }
}
