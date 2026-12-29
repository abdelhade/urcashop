<script setup lang="ts">
import { Head, InfiniteScroll, Link, router } from '@inertiajs/vue3';
import LoadingMore from '@/Components/LoadingMore.vue';
import { computed, ref } from 'vue';
import { orderStatusClass as statusClass } from '@/composables/useOrderStatus';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';

interface OrderRow {
    id: number;
    number: string;
    status: string;
    status_label: string;
    next_statuses: string[];
    next_status: string | null;
    invoiced_at: string | null;
    payment_method: string;
    payment_status: string;
    customer_name: string;
    customer_phone: string;
    items_count: number;
    total: string;
    currency: string;
    created_at: string;
}

const props = defineProps<{
    orders: { data: OrderRow[]; total: number };
    filters: { status: string; payment_method: string; search: string };
    statusLabels: Record<string, string>;
    methodLabels: Record<string, string>;
    statusCounts: Record<string, number>;
    customerDataLocked?: boolean;
    lockReason?: string | null;
}>();

const search = ref(props.filters.search);
const method = ref(props.filters.payment_method);
const status = ref(props.filters.status);

function apply() {
    selected.value = [];
    router.get('/dashboard/orders', { status: status.value || undefined, payment_method: method.value || undefined, search: search.value || undefined }, { preserveState: true });
}

const updating = ref<number | null>(null);

function changeStatus(order: OrderRow, event: Event) {
    const select = event.target as HTMLSelectElement;
    const to = select.value;
    if (!to || to === order.status) {
        return;
    }

    const label = props.statusLabels[to] ?? to;
    const warning =
        to === 'cancelled'
            ? '\nسيتم إرجاع الكميات المحجوزة للمخزون.'
            : order.status === 'cancelled'
              ? '\nسيتم خصم الكميات من المخزون مرة أخرى.'
              : '';
    if (!confirm(`تغيير حالة الطلب ${order.number} إلى "${label}"؟${warning}`)) {
        select.value = order.status;
        return;
    }

    updating.value = order.id;
    router.patch(
        `/dashboard/orders/${order.id}/status`,
        { status: to },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                updating.value = null;
                select.value = order.status;
            },
        },
    );
}

const selected = ref<number[]>([]);
const bulkStatus = ref('');
const bulkBusy = ref(false);

const allSelected = computed(() => props.orders.data.length > 0 && props.orders.data.every((o) => selected.value.includes(o.id)));
const someSelected = computed(() => selected.value.length > 0 && !allSelected.value);

function toggleAll() {
    selected.value = allSelected.value ? [] : props.orders.data.map((o) => o.id);
}

type BulkAction = 'status' | 'next' | 'invoice' | 'receive';

function bulkConfirmMessage(action: BulkAction, count: number): string {
    const chosen = props.orders.data.filter((o) => selected.value.includes(o.id));

    switch (action) {
        case 'status': {
            const label = props.statusLabels[bulkStatus.value] ?? bulkStatus.value;
            const warning = bulkStatus.value === 'cancelled' ? '\nسيتم إرجاع الكميات المحجوزة للمخزون.' : '';
            return `تغيير حالة ${count} طلب إلى "${label}"؟${warning}`;
        }
        case 'next': {
            const stuck = chosen.filter((o) => !o.next_status).length;
            return `نقل ${count} طلب إلى الحالة التالية؟${stuck ? `\n${stuck} طلب ليس له حالة تالية وسيتم تخطيه.` : ''}`;
        }
        case 'invoice': {
            const already = chosen.filter((o) => o.invoiced_at).length;
            return `فوترة ${count} طلب؟${already ? `\n${already} طلب مفوتر بالفعل وسيتم تخطيه.` : ''}`;
        }
        case 'receive':
            return `تسجيل استلام ${count} طلب؟\nستتحول إلى "${props.statusLabels.delivered ?? 'تم التسليم'}" ويُسجَّل الدفع عند الاستلام كمدفوع.`;
    }
}

function runBulk(action: BulkAction) {
    const count = selected.value.length;
    if (!count || (action === 'status' && !bulkStatus.value)) {
        return;
    }
    if (!confirm(bulkConfirmMessage(action, count))) {
        return;
    }

    bulkBusy.value = true;
    router.post(
        '/dashboard/orders/bulk',
        { action, ids: selected.value, status: action === 'status' ? bulkStatus.value : undefined },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                selected.value = [];
                bulkStatus.value = '';
            },
            onFinish: () => {
                bulkBusy.value = false;
            },
        },
    );
}

const when = (iso: string) => new Date(iso).toLocaleString('ar-EG', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const total = Object.values(props.statusCounts).reduce((a, b) => a + Number(b), 0);
const inputCls = 'rounded-md border border-k-200 bg-surface px-2 py-1 text-xs focus:border-c-500 focus:outline-none';
</script>

<template>
    <Head title="الطلبات" />

    <DashboardLayout>
        <div v-if="customerDataLocked" class="flex flex-wrap items-center gap-2 rounded-lg border border-y-300 bg-y-50 px-3 py-2 text-xs font-semibold text-y-900">
            <span>{{ lockReason }} المتجر شغال ويستقبل طلبات، لكن بيانات العملاء مخفية.</span>
            <Link href="/dashboard/billing" class="ms-auto rounded bg-y-500 px-2 py-0.5 font-bold text-kd-900 hover:bg-y-400">الباقة والفوترة</Link>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="me-auto">
                <h1 class="text-base font-extrabold leading-tight text-k-900">الطلبات</h1>
                <p class="text-[14px] text-k-500">حدد طلبات لتنفيذ إجراء جماعي، أو غيّر الحالة مباشرة من عمود "الحالة"</p>
            </div>
            <form class="flex flex-wrap items-center gap-1.5" @submit.prevent="apply()">
                <input v-model="search" type="search" placeholder="رقم الطلب، الاسم أو الهاتف…" :class="[inputCls, 'w-52']" />
                <select v-model="status" :class="inputCls" @change="apply()">
                    <option value="">كل الحالات ({{ total }})</option>
                    <option v-for="(label, key) in statusLabels" :key="key" :value="key">{{ label }} ({{ statusCounts[key] ?? 0 }})</option>
                </select>
                <select v-model="method" :class="inputCls" @change="apply()">
                    <option value="">كل طرق الدفع</option>
                    <option v-for="(label, key) in methodLabels" :key="key" :value="key">{{ label }}</option>
                </select>
                <button type="submit" class="rounded-md bg-kd-800 px-3 py-1 text-xs font-bold text-white hover:bg-kd-900">بحث</button>
            </form>
        </div>

        <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-lg border border-k-200 bg-surface">
            <div v-if="selected.length" class="flex flex-wrap items-center gap-1.5 border-b border-c-200 bg-c-50 px-3 py-1.5 text-xs">
                <span class="font-bold text-c-800">تم تحديد {{ selected.length }} طلب</span>
                <button type="button" class="text-k-500 underline hover:text-k-800" @click="selected = []">إلغاء التحديد</button>
                <span class="mx-1 h-4 w-px bg-c-200"></span>
                <select v-model="bulkStatus" :class="inputCls" :disabled="bulkBusy">
                    <option value="">تغيير الحالة إلى…</option>
                    <option v-for="(label, key) in statusLabels" :key="key" :value="key">{{ label }}</option>
                </select>
                <button
                    type="button"
                    class="rounded-md bg-kd-800 px-3 py-1 font-bold text-white hover:bg-kd-900 disabled:opacity-50"
                    :disabled="bulkBusy || !bulkStatus"
                    @click="runBulk('status')"
                >
                    تطبيق
                </button>
                <span class="mx-1 h-4 w-px bg-c-200"></span>
                <button
                    type="button"
                    class="rounded-md border border-k-200 bg-surface px-3 py-1 font-bold text-k-800 hover:bg-k-50 disabled:opacity-50"
                    :disabled="bulkBusy"
                    @click="runBulk('next')"
                >
                    انتقال للتالي
                </button>
                <button
                    type="button"
                    class="rounded-md border border-k-200 bg-surface px-3 py-1 font-bold text-k-800 hover:bg-k-50 disabled:opacity-50"
                    :disabled="bulkBusy"
                    @click="runBulk('invoice')"
                >
                    فوترة
                </button>
                <button
                    type="button"
                    class="rounded-md bg-c-600 px-3 py-1 font-bold text-white hover:bg-c-700 disabled:opacity-50"
                    :disabled="bulkBusy"
                    @click="runBulk('receive')"
                >
                    استلام
                </button>
            </div>
            <InfiniteScroll data="orders" preserve-url class="min-h-0 flex-1 overflow-auto">
                <table class="w-full text-xs">
                    <thead class="sticky top-0 bg-k-50 text-[14px] text-k-500">
                        <tr>
                            <th class="w-8 px-3 py-2">
                                <input
                                    type="checkbox"
                                    class="rounded border-k-300 text-c-600"
                                    :checked="allSelected"
                                    :indeterminate="someSelected"
                                    :disabled="!orders.data.length"
                                    title="تحديد الكل"
                                    @change="toggleAll()"
                                />
                            </th>
                            <th class="px-3 py-2 text-start font-semibold">الطلب</th>
                            <th class="px-3 py-2 text-start font-semibold">العميل</th>
                            <th class="px-3 py-2 text-start font-semibold">الحالة</th>
                            <th class="px-3 py-2 text-start font-semibold">الدفع</th>
                            <th class="px-3 py-2 text-start font-semibold">الأصناف</th>
                            <th class="px-3 py-2 text-end font-semibold">الإجمالي</th>
                            <th class="px-3 py-2 text-start font-semibold">التاريخ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-k-100">
                        <tr
                            v-for="o in orders.data"
                            :key="o.id"
                            :class="['cursor-pointer', selected.includes(o.id) ? 'bg-c-50/60 hover:bg-c-50' : 'hover:bg-k-50/70']"
                            @click="router.visit(`/dashboard/orders/${o.id}`)"
                        >
                            <td class="px-3 py-2" @click.stop>
                                <input v-model="selected" type="checkbox" :value="o.id" class="rounded border-k-300 text-c-600" />
                            </td>
                            <td class="px-3 py-2">
                                <Link :href="`/dashboard/orders/${o.id}`" class="font-mono font-bold text-k-900 hover:text-c-700" dir="ltr" @click.stop>{{ o.number }}</Link>
                                <span
                                    v-if="o.invoiced_at"
                                    class="ms-1.5 rounded bg-c-100 px-1.5 py-0.5 text-[12px] font-bold text-c-700"
                                    :title="`فوترة: ${when(o.invoiced_at)}`"
                                >
                                    مفوتر
                                </span>
                            </td>
                            <td class="px-3 py-2" :class="customerDataLocked ? 'blur-xs select-none' : ''">
                                <div class="font-semibold text-k-800">{{ o.customer_name }}</div>
                                <div class="text-[14px] text-k-500" dir="ltr">{{ o.customer_phone }}</div>
                            </td>
                            <td class="px-3 py-2" @click.stop>
                                <select
                                    v-if="o.next_statuses.length"
                                    :value="o.status"
                                    :disabled="updating === o.id"
                                    :class="[
                                        'cursor-pointer rounded-full border-0 px-2 py-0.5 text-[13px] font-bold focus:outline-none focus:ring-2 focus:ring-c-500 disabled:opacity-50',
                                        statusClass(o.status),
                                    ]"
                                    @change="changeStatus(o, $event)"
                                >
                                    <option :value="o.status">{{ o.status_label }}</option>
                                    <option v-for="s in o.next_statuses" :key="s" :value="s">{{ statusLabels[s] ?? s }}</option>
                                </select>
                                <span v-else :class="['rounded-full px-2 py-0.5 text-[13px] font-bold', statusClass(o.status)]">{{ o.status_label }}</span>
                            </td>
                            <td class="px-3 py-2">
                                <div class="text-k-700">{{ methodLabels[o.payment_method] ?? o.payment_method }}</div>
                                <div :class="['text-[13px] font-bold', o.payment_status === 'paid' ? 'text-c-700' : o.payment_status === 'failed' ? 'text-m-600' : 'text-k-400']">
                                    {{ o.payment_status === 'paid' ? 'مدفوع' : o.payment_status === 'failed' ? 'فشل' : 'غير مدفوع' }}
                                </div>
                            </td>
                            <td class="px-3 py-2 tabular-nums">{{ o.items_count }}</td>
                            <td class="px-3 py-2 text-end font-bold tabular-nums">{{ o.total }} <span class="text-[13px] text-k-400">{{ o.currency }}</span></td>
                            <td class="px-3 py-2 text-k-500">{{ when(o.created_at) }}</td>
                        </tr>
                        <tr v-if="!orders.data.length">
                            <td colspan="8" class="px-3 py-10 text-center text-k-500">لا توجد طلبات مطابقة.</td>
                        </tr>
                    </tbody>
                </table>
                <template #loading><LoadingMore /></template>
            </InfiniteScroll>
            <div v-if="orders.total" class="border-t border-k-200 bg-k-50 px-3 py-1.5 text-[14px] text-k-500">
                عرض {{ orders.data.length }} من {{ orders.total }}
            </div>
        </div>
    </DashboardLayout>
</template>
