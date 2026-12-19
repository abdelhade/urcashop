<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { dateOnly, invoiceStatusClass, money } from '@/composables/usePlatform';
import AdminLayout from '@/Layouts/AdminLayout.vue';

interface InvoiceRow {
    id: number;
    number: string;
    tenant_id: string | null;
    tenant_name: string;
    period: string;
    plan_name: string;
    billing_cycle: string;
    subscription_amount: string;
    store_currency: string;
    gmv: string;
    orders_count: number;
    commission_rate: number;
    commission_amount: string;
    total: string;
    status: string;
    status_label: string;
    note: string | null;
    due_at: string | null;
    paid_at: string | null;
}

const props = defineProps<{
    invoices: { data: InvoiceRow[]; links: { url: string | null; label: string; active: boolean }[]; from: number | null; to: number | null; total: number };
    filters: { status: string; search: string };
    statusLabels: Record<string, string>;
    statusCounts: Record<string, number>;
    totals: { open: number; overdue: number; paid: number };
    defaultMonth: string;
    currency: string;
    graceDays: number;
}>();

const search = ref(props.filters.search);
const allCount = computed(() => Object.values(props.statusCounts).reduce((a, b) => a + Number(b), 0));
const issueForm = useForm({ month: props.defaultMonth });
const expanded = ref<number | null>(null);

function apply(status = props.filters.status) {
    router.get('/admin/invoices', { status: status || undefined, search: search.value || undefined }, { preserveState: true });
}

const issue = () => issueForm.post('/admin/invoices/issue', { preserveScroll: true });
const opts = { preserveScroll: true };

function markPaid(i: InvoiceRow) {
    if (confirm(`تسجيل سداد ${i.number} بمبلغ ${money(i.total, props.currency)}؟`)) router.post(`/admin/invoices/${i.id}/paid`, {}, opts);
}

function voidInvoice(i: InvoiceRow) {
    const reason = prompt(`سبب إلغاء ${i.number} (اختياري):`);
    if (reason !== null) router.post(`/admin/invoices/${i.id}/void`, { reason }, opts);
}

function approve(i: InvoiceRow) {
    const value = prompt(`إجمالي ${i.number} بالـ ${props.currency} (اتركه كما هو للاعتماد):`, String(Number(i.total)));
    if (value !== null) router.post(`/admin/invoices/${i.id}/approve`, { total: value === '' ? null : Number(value) }, opts);
}

const isOpen = (s: string) => ['issued', 'review', 'overdue'].includes(s);
const inputCls = 'rounded-md border border-k-200 bg-surface px-2 py-1 text-xs focus:border-c-500 focus:outline-none';
</script>

<template>
    <Head title="الفواتير" />

    <AdminLayout>
        <div class="flex flex-wrap items-center gap-2">
            <div class="me-auto">
                <h1 class="text-base font-extrabold text-k-900">فواتير التجار</h1>
                <p class="text-[13px] text-k-500">فاتورة شهرية = رسوم الباقة + عمولة المبيعات المُسلّمة. المتأخرة أكثر من {{ graceDays }} يومًا توقف المتجر تلقائيًا.</p>
            </div>
            <form class="flex items-center gap-1.5 rounded-md border border-k-200 bg-surface p-1" @submit.prevent="issue">
                <label class="px-1 text-[13px] font-bold text-k-600">إصدار فواتير شهر</label>
                <input v-model="issueForm.month" type="month" required :class="inputCls" />
                <button type="submit" :disabled="issueForm.processing" class="rounded-md bg-c-500 px-3 py-1 text-xs font-bold text-white hover:bg-c-600 disabled:opacity-50">
                    {{ issueForm.processing ? 'جاري الحساب…' : 'إصدار' }}
                </button>
            </form>
        </div>
        <p v-if="issueForm.errors.month" class="text-[13px] text-m-600">{{ issueForm.errors.month }}</p>

        <section class="grid grid-cols-3 gap-2">
            <div class="relative overflow-hidden rounded-lg border border-k-200 bg-surface px-3 py-2">
                <span class="absolute inset-x-0 top-0 h-0.5 bg-c-500"></span>
                <div class="text-[13px] font-semibold text-k-500">مستحقة (لم يحن موعدها)</div>
                <div class="text-lg font-extrabold tabular-nums">{{ money(totals.open, currency) }}</div>
            </div>
            <div class="relative overflow-hidden rounded-lg border border-k-200 bg-surface px-3 py-2">
                <span class="absolute inset-x-0 top-0 h-0.5 bg-m-500"></span>
                <div class="text-[13px] font-semibold text-k-500">متأخرة</div>
                <div class="text-lg font-extrabold tabular-nums text-m-600">{{ money(totals.overdue, currency) }}</div>
            </div>
            <div class="relative overflow-hidden rounded-lg border border-k-200 bg-surface px-3 py-2">
                <span class="absolute inset-x-0 top-0 h-0.5 bg-k-800"></span>
                <div class="text-[13px] font-semibold text-k-500">محصّلة (الإجمالي)</div>
                <div class="text-lg font-extrabold tabular-nums">{{ money(totals.paid, currency) }}</div>
            </div>
        </section>

        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" :class="['rounded-full px-3 py-1 text-[13px] font-bold', !filters.status ? 'bg-c-500 text-white' : 'bg-surface text-k-600 hover:bg-k-200']" @click="apply('')">
                الكل <span class="opacity-70">{{ allCount }}</span>
            </button>
            <button
                v-for="(label, key) in statusLabels"
                :key="key"
                type="button"
                :class="['rounded-full px-3 py-1 text-[13px] font-bold', filters.status === key ? 'bg-c-500 text-white' : 'bg-surface text-k-600 hover:bg-k-200']"
                @click="apply(String(key))"
            >
                {{ label }} <span class="opacity-70">{{ statusCounts[key] ?? 0 }}</span>
            </button>
            <form class="ms-auto flex items-center gap-1.5" @submit.prevent="apply()">
                <input v-model="search" type="search" placeholder="رقم الفاتورة أو المتجر…" :class="[inputCls, 'w-48']" />
                <button type="submit" class="rounded-md bg-kd-800 px-3 py-1 text-xs font-bold text-white">بحث</button>
            </form>
        </div>

        <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-lg border border-k-200 bg-surface">
            <div class="min-h-0 flex-1 overflow-auto">
                <table class="w-full text-xs">
                    <thead class="sticky top-0 bg-k-50 text-[13px] text-k-500">
                        <tr>
                            <th class="px-3 py-2 text-start font-semibold">الفاتورة</th>
                            <th class="px-3 py-2 text-start font-semibold">المتجر</th>
                            <th class="px-3 py-2 text-end font-semibold">الاشتراك</th>
                            <th class="px-3 py-2 text-end font-semibold">المبيعات × العمولة</th>
                            <th class="px-3 py-2 text-end font-semibold">الإجمالي</th>
                            <th class="px-3 py-2 text-start font-semibold">الحالة</th>
                            <th class="px-3 py-2 text-end font-semibold">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-k-100">
                        <template v-for="i in invoices.data" :key="i.id">
                            <tr class="hover:bg-k-50/70">
                                <td class="px-3 py-2">
                                    <button type="button" class="font-mono font-bold text-k-900 hover:text-c-700" dir="ltr" @click="expanded = expanded === i.id ? null : i.id">{{ i.number }}</button>
                                    <div class="text-[12px] text-k-400">{{ i.period }} · {{ i.plan_name }}</div>
                                </td>
                                <td class="px-3 py-2">
                                    <Link v-if="i.tenant_id" :href="`/admin/tenants/${i.tenant_id}`" class="font-semibold text-k-800 hover:text-c-700">{{ i.tenant_name }}</Link>
                                    <span v-else class="text-k-500">{{ i.tenant_name }} <span class="text-[12px]">(محذوف)</span></span>
                                </td>
                                <td class="px-3 py-2 text-end tabular-nums">
                                    {{ money(i.subscription_amount) }}
                                    <div v-if="i.billing_cycle === 'yearly'" class="text-[12px] text-k-400">سنوي</div>
                                </td>
                                <td class="px-3 py-2 text-end tabular-nums">
                                    <div>{{ money(i.commission_amount) }}</div>
                                    <div class="text-[12px] text-k-400">{{ money(i.gmv, i.store_currency) }} × {{ (i.commission_rate * 100).toFixed(2).replace(/\.?0+$/, '') }}%</div>
                                </td>
                                <td class="px-3 py-2 text-end font-extrabold tabular-nums">{{ money(i.total) }} <span class="text-[12px] font-normal text-k-400">{{ currency }}</span></td>
                                <td class="px-3 py-2">
                                    <span :class="['rounded-full px-2 py-0.5 text-[12px] font-bold', invoiceStatusClass(i.status)]">{{ i.status_label }}</span>
                                    <div class="mt-0.5 text-[12px] text-k-400">
                                        <template v-if="i.paid_at">سُدّدت {{ dateOnly(i.paid_at) }}</template>
                                        <template v-else-if="isOpen(i.status)">الاستحقاق {{ dateOnly(i.due_at) }}</template>
                                    </div>
                                </td>
                                <td class="px-3 py-2">
                                    <div class="flex items-center justify-end gap-2.5 whitespace-nowrap">
                                        <button v-if="i.status === 'review'" type="button" class="font-bold text-y-800 hover:underline" @click="approve(i)">اعتماد</button>
                                        <button v-if="isOpen(i.status)" type="button" class="font-bold text-c-600 hover:underline" @click="markPaid(i)">تسجيل سداد</button>
                                        <button v-if="isOpen(i.status)" type="button" class="font-bold text-m-600 hover:underline" @click="voidInvoice(i)">إلغاء</button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="expanded === i.id || (i.note && i.status === 'review')">
                                <td colspan="7" class="bg-k-50 px-3 py-2 text-[13px] text-k-600">
                                    <div>عدد الطلبات المُسلّمة: <b>{{ i.orders_count }}</b> · عملة المتجر: {{ i.store_currency }}</div>
                                    <p v-if="i.note" class="mt-1 whitespace-pre-line rounded bg-y-50 p-1.5 text-y-900">{{ i.note }}</p>
                                </td>
                            </tr>
                        </template>
                        <tr v-if="!invoices.data.length">
                            <td colspan="7" class="px-3 py-10 text-center text-k-500">لا توجد فواتير. تُصدر تلقائيًا أول كل شهر، أو من زر «إصدار» بالأعلى.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="invoices.total" class="flex flex-wrap items-center justify-between gap-2 border-t border-k-200 bg-k-50 px-3 py-1.5 text-[13px] text-k-500">
                <span>عرض {{ invoices.from }}–{{ invoices.to }} من {{ invoices.total }}</span>
                <nav v-if="invoices.links.length > 3" class="flex flex-wrap items-center gap-1" dir="ltr">
                    <template v-for="(l, idx) in invoices.links" :key="idx">
                        <Link v-if="l.url" :href="l.url" preserve-scroll :class="['min-w-6 rounded px-2 py-0.5 text-center font-semibold', l.active ? 'bg-c-500 text-white' : 'text-k-700 hover:bg-k-200']" v-html="l.label" />
                        <span v-else class="min-w-6 px-2 py-0.5 text-center text-k-300" v-html="l.label" />
                    </template>
                </nav>
            </div>
        </div>
    </AdminLayout>
</template>
