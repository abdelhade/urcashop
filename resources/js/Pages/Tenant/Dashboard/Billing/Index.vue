<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import type { BillingSummary } from '@/types';

interface InvoiceRow {
    id: number;
    number: string | null;
    type: string;
    type_label: string;
    period_start: string | null;
    period_end: string | null;
    subscription_amount: string;
    setup_amount: string;
    usage_amount: string;
    orders_count: number;
    order_fee: string | null;
    total: string;
    status: string;
    status_label: string;
    due_at: string | null;
    paid_at: string | null;
}

interface TransactionRow {
    id: number;
    type: string;
    type_label: string;
    amount: string;
    balance_after: string | null;
    reference: string | null;
    note: string | null;
    at: string | null;
}

const props = defineProps<{
    billing: BillingSummary;
    currency: string;
    invoices: InvoiceRow[];
    transactions: TransactionRow[];
}>();

const money = (n: number | string | null | undefined) => {
    if (n === null || n === undefined || n === '') return '—';
    return `${Number(n).toLocaleString('en-US', { maximumFractionDigits: 2 })} ${props.currency}`;
};

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('ar-EG', { dateStyle: 'medium', timeStyle: 'short' }) : '—');
const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('ar-EG', { dateStyle: 'medium' }) : '—');

const modeHint = computed(() => {
    switch (props.billing.billing_mode) {
        case 'free':
            return 'مجاني حتى اكتمال عدد الطلبات المحدد، وبعدها يتوقف استقبال طلبات جديدة لحد الترقية.';
        case 'prepaid':
            return 'يُخصم رسوم كل طلب تام من رصيدك. لو الرصيد أقل من رسوم الطلب، تظل الطلبات تصل لكن بيانات العملاء مخفية حتى الشحن.';
        case 'invoice':
            return 'رسوم الاشتراك الأولى مرة واحدة، وبعدها تُراكَم رسوم الطلبات التامة وتُصدر فاتورة عندما يصل المستحق للحد.';
        case 'annual':
            return 'سنة كاملة بطلبات غير محدودة وبدون رسوم على الطلب. لو انتهت السنة تظل بيانات العملاء مخفية حتى التجديد.';
        default:
            return '';
    }
});

const cards = computed(() => {
    const b = props.billing;
    const list: { label: string; value: string; sub: string }[] = [
        { label: 'طلبات تامة', value: String(b.completed_orders_count), sub: b.max_completed_orders ? `من ${b.max_completed_orders}` : 'بدون حد' },
        { label: 'رسوم الطلب التام', value: money(b.effective_order_fee), sub: b.discount_rate ? `خصم ${(b.discount_rate * 100).toFixed(0)}% من ${money(b.order_fee)}` : 'لكل طلب مُسلّم' },
    ];
    if (b.billing_mode === 'prepaid') {
        list.push({ label: 'رصيد الدفع المسبق', value: money(b.wallet_balance), sub: 'تواصل مع إدارة المنصة للشحن' });
    }
    if (b.billing_mode === 'invoice') {
        list.push({ label: 'مستحق متراكم', value: money(b.unbilled_amount), sub: `${b.unbilled_orders_count} طلب · الفاتورة عند ${money(b.invoice_threshold)}` });
        list.push({ label: 'رسوم الاشتراك الأولى', value: money(b.setup_fee), sub: b.setup_fee_paid_at ? `سُدّدت ${day(b.setup_fee_paid_at)}` : 'لم تُسجّل بعد' });
    }
    if (b.billing_mode === 'annual') {
        list.push({ label: 'نهاية الاشتراك السنوي', value: day(b.current_period_ends_at), sub: `السعر السنوي ${money(b.price_yearly)}` });
    }
    return list;
});

const statusClass = (s: string) =>
    s === 'paid'
        ? 'bg-kd-800 text-white'
        : s === 'overdue'
          ? 'bg-m-100 text-m-700'
          : s === 'review'
            ? 'bg-y-100 text-y-800'
            : 'bg-c-50 text-c-700';

const card = 'rounded-lg border border-k-200 bg-surface p-3';
const h2 = 'mb-2 text-xs font-extrabold text-k-900';
</script>

<template>
    <Head title="الباقة والفوترة" />

    <DashboardLayout>
        <div class="space-y-3">
            <div>
                <h1 class="text-base font-extrabold leading-tight">الباقة والفوترة</h1>
                <p class="text-[14px] text-k-500">{{ billing.plan_name }} · {{ modeHint }}</p>
            </div>

            <div v-if="billing.customer_data_locked" class="rounded-lg border border-y-300 bg-y-50 px-3 py-2 text-xs font-semibold text-y-900">
                {{ billing.lock_reason }}
            </div>
            <div v-if="billing.free_limit_reached" class="rounded-lg border border-m-200 bg-m-50 px-3 py-2 text-xs font-semibold text-m-800">
                وصل متجرك للحد الأقصى لطلبات الباقة المجانية، ولا يستقبل طلبات جديدة حاليًا. تواصل مع إدارة المنصة للترقية.
            </div>

            <section class="grid grid-cols-2 gap-2 lg:grid-cols-4">
                <div v-for="c in cards" :key="c.label" class="relative overflow-hidden rounded-lg border border-k-200 bg-surface px-3 py-2">
                    <span class="absolute inset-x-0 top-0 h-0.5 bg-c-500"></span>
                    <div class="text-[14px] font-semibold text-k-500">{{ c.label }}</div>
                    <div class="mt-0.5 truncate text-lg font-extrabold tabular-nums">{{ c.value }}</div>
                    <div class="truncate text-[13px] text-k-400">{{ c.sub }}</div>
                </div>
            </section>

            <div class="grid items-start gap-3 lg:grid-cols-2">
                <div :class="card">
                    <h2 :class="h2">فواتير المنصة</h2>
                    <table v-if="invoices.length" class="w-full text-xs">
                        <tbody class="divide-y divide-k-100">
                            <tr v-for="i in invoices" :key="i.id">
                                <td class="py-1.5">
                                    <div class="font-mono font-bold" dir="ltr">{{ i.number }}</div>
                                    <div class="text-k-400">{{ i.type_label }}<template v-if="i.orders_count"> · {{ i.orders_count }} طلب</template></div>
                                </td>
                                <td class="py-1.5 text-end font-bold tabular-nums">{{ money(i.total) }}</td>
                                <td class="py-1.5 ps-2 text-end">
                                    <span :class="['rounded-full px-2 py-0.5 text-[13px] font-bold', statusClass(i.status)]">{{ i.status_label }}</span>
                                    <div class="mt-0.5 text-[13px] text-k-400">
                                        <template v-if="i.paid_at">سُدّدت {{ day(i.paid_at) }}</template>
                                        <template v-else-if="i.due_at">الاستحقاق {{ day(i.due_at) }}</template>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="py-3 text-center text-[14px] text-k-400">لا توجد فواتير بعد.</p>
                </div>

                <div :class="card">
                    <h2 :class="h2">حركات الرصيد</h2>
                    <table v-if="transactions.length" class="w-full text-xs">
                        <tbody class="divide-y divide-k-100">
                            <tr v-for="t in transactions" :key="t.id">
                                <td class="py-1.5">
                                    <div class="font-bold">{{ t.type_label }}</div>
                                    <div class="text-k-400">{{ t.note || t.reference || '' }} · {{ when(t.at) }}</div>
                                </td>
                                <td class="py-1.5 text-end tabular-nums" :class="Number(t.amount) < 0 ? 'text-m-600' : 'text-c-700'">
                                    {{ Number(t.amount) > 0 ? '+' : '' }}{{ money(t.amount) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="py-3 text-center text-[14px] text-k-400">لا توجد حركات رصيد بعد.</p>
                </div>
            </div>

            <p class="text-[14px] text-k-500">
                الشحن وتسجيل السداد يتم من إدارة المنصة يدويًا بعد التحويل. المتجر يظل شغالًا ويستقبل الطلبات في كل الأحوال، والفرق فقط في ظهور بيانات العملاء وإتاحة طلبات جديدة على الباقة المجانية.
            </p>
        </div>
    </DashboardLayout>
</template>
