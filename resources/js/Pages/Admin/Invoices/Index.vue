<script setup lang="ts">
import { Head, InfiniteScroll, Link, router } from '@inertiajs/vue3';
import LoadingMore from '@/Components/LoadingMore.vue';
import { computed, ref } from 'vue';
import { dateOnly, invoiceStatusClass, money } from '@/composables/usePlatform';
import AdminLayout from '@/Layouts/AdminLayout.vue';

interface InvoiceRow {
    id: number;
    number: string;
    tenant_id: string | null;
    tenant_name: string;
    period: string;
    period_start: string | null;
    period_end: string | null;
    plan_name: string;
    billing_cycle: string;
    type: string;
    type_label: string;
    subscription_amount: string;
    setup_amount: string;
    usage_amount: string;
    order_fee: string | null;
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
    invoices: { data: InvoiceRow[]; total: number };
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
const expanded = ref<number | null>(null);
const issuing = ref(false);

function apply(status = props.filters.status) {
    router.get('/admin/invoices', { status: status || undefined, search: search.value || undefined }, { preserveState: true });
}

const issue = () =>
    router.post('/admin/invoices/issue', {}, { preserveScroll: true, onStart: () => (issuing.value = true), onFinish: () => (issuing.value = false) });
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
                <p class="text-[14px] text-k-500">رسوم اشتراك أولى، ورسوم طلبات تامة تُفوتر عند وصولها للحد، واشتراكات سنوية. الفاتورة المتأخرة أكثر من {{ graceDays }} يومًا تُخفى بيانات العملاء حتى السداد ولا يتوقف المتجر.</p>
            </div>
            <button type="button" :disabled="issuing" class="rounded-md bg-c-500 px-3 py-1.5 text-xs font-bold text-white hover:bg-c-600 disabled:opacity-50" @click="issue">
                {{ issuing ? 'جاري الحساب…' : 'إصدار فواتير الاستخدام المستحقة' }}
            </button>
        </div>

        <section class="grid grid-cols-3 gap-2">
            <div class="relative overflow-hidden rounded-lg border border-k-200 bg-surface px-3 py-2">
                <span class="absolute inset-x-0 top-0 h-0.5 bg-c-500"></span>
                <div class="text-[14px] font-semibold text-k-500">مستحقة (لم يحن موعدها)</div>
                <div class="text-lg font-extrabold tabular-nums">{{ money(totals.open, currency) }}</div>
            </div>
            <div class="relative overflow-hidden rounded-lg border border-k-200 bg-surface px-3 py-2">
                <span class="absolute inset-x-0 top-0 h-0.5 bg-m-500"></span>
                <div class="text-[14px] font-semibold text-k-500">متأخرة</div>
                <div class="text-lg font-extrabold tabular-nums text-m-600">{{ money(totals.overdue, currency) }}</div>
            </div>
            <div class="relative overflow-hidden rounded-lg border border-k-200 bg-surface px-3 py-2">
                <span class="absolute inset-x-0 top-0 h-0.5 bg-k-800"></span>
                <div class="text-[14px] font-semibold text-k-500">محصّلة (الإجمالي)</div>
                <div class="text-lg font-extrabold tabular-nums">{{ money(totals.paid, currency) }}</div>
            </div>
        </section>

        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" :class="['rounded-full px-3 py-1 text-[14px] font-bold', !filters.status ? 'bg-c-500 text-white' : 'bg-surface text-k-600 hover:bg-k-200']" @click="apply('')">
                الكل <span class="opacity-70">{{ allCount }}</span>
            </button>
            <button
                v-for="(label, key) in statusLabels"
                :key="key"
                type="button"
                :class="['rounded-full px-3 py-1 text-[14px] font-bold', filters.status === key ? 'bg-c-500 text-white' : 'bg-surface text-k-600 hover:bg-k-200']"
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
            <InfiniteScroll data="invoices" preserve-url class="min-h-0 flex-1 overflow-auto">
                <table class="w-full text-xs">
                    <thead class="sticky top-0 bg-k-50 text-[14px] text-k-500">
                        <tr>
                            <th class="px-3 py-2 text-start font-semibold">الفاتورة</th>
                            <th class="px-3 py-2 text-start font-semibold">المتجر</th>
                            <th class="px-3 py-2 text-end font-semibold">البند</th>
                            <th class="px-3 py-2 text-end font-semibold">الاستخدام</th>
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
                                    <div class="text-[13px] text-k-400">{{ i.period_start }} ← {{ i.period_end }} · {{ i.plan_name }}</div>
                                </td>
                                <td class="px-3 py-2">
                                    <Link v-if="i.tenant_id" :href="`/admin/tenants/${i.tenant_id}`" class="font-semibold text-k-800 hover:text-c-700">{{ i.tenant_name }}</Link>
                                    <span v-else class="text-k-500">{{ i.tenant_name }} <span class="text-[13px]">(محذوف)</span></span>
                                </td>
                                <td class="px-3 py-2 text-end tabular-nums">
                                    <div class="font-semibold">{{ i.type_label }}</div>
                                    <div class="text-[13px] text-k-400">
                                        <template v-if="i.type === 'setup'">{{ money(i.setup_amount) }} مرة واحدة</template>
                                        <template v-else-if="i.type === 'annual'">{{ money(i.subscription_amount) }} سنوي</template>
                                        <template v-else>رسوم طلبات تامة</template>
                                    </div>
                                </td>
                                <td class="px-3 py-2 text-end tabular-nums">
                                    <template v-if="i.type === 'usage'">
                                        <div>{{ money(i.usage_amount) }}</div>
                                        <div class="text-[13px] text-k-400">{{ i.orders_count }} طلب × {{ money(i.order_fee) }}</div>
                                    </template>
                                    <span v-else class="text-k-400">—</span>
                                </td>
                                <td class="px-3 py-2 text-end font-extrabold tabular-nums">{{ money(i.total) }} <span class="text-[13px] font-normal text-k-400">{{ currency }}</span></td>
                                <td class="px-3 py-2">
                                    <span :class="['rounded-full px-2 py-0.5 text-[13px] font-bold', invoiceStatusClass(i.status)]">{{ i.status_label }}</span>
                                    <div class="mt-0.5 text-[13px] text-k-400">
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
                                <td colspan="7" class="bg-k-50 px-3 py-2 text-[14px] text-k-600">
                                    <div>نوع الفاتورة: <b>{{ i.type_label }}</b><template v-if="i.type === 'usage'"> · عدد الطلبات التامة: <b>{{ i.orders_count }}</b> · رسوم الطلب: <b>{{ money(i.order_fee) }}</b></template></div>
                                    <p v-if="i.note" class="mt-1 whitespace-pre-line rounded bg-y-50 p-1.5 text-y-900">{{ i.note }}</p>
                                </td>
                            </tr>
                        </template>
                        <tr v-if="!invoices.data.length">
                            <td colspan="7" class="px-3 py-10 text-center text-k-500">لا توجد فواتير. تُصدر فواتير الاستخدام تلقائيًا عند وصول المستحق للحد، أو من زر «إصدار» بالأعلى.</td>
                        </tr>
                    </tbody>
                </table>
                <template #loading><LoadingMore /></template>
            </InfiniteScroll>
            <div v-if="invoices.total" class="border-t border-k-200 bg-k-50 px-3 py-1.5 text-[14px] text-k-500">
                عرض {{ invoices.data.length }} من {{ invoices.total }}
            </div>
        </div>
    </AdminLayout>
</template>
