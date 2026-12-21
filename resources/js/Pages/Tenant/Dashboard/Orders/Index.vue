<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { orderStatusClass as statusClass } from '@/composables/useOrderStatus';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';

interface OrderRow {
    id: number;
    number: string;
    status: string;
    status_label: string;
    next_statuses: string[];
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
    orders: { data: OrderRow[]; links: { url: string | null; label: string; active: boolean }[]; from: number | null; to: number | null; total: number };
    filters: { status: string; payment_method: string; search: string };
    statusLabels: Record<string, string>;
    methodLabels: Record<string, string>;
    statusCounts: Record<string, number>;
}>();

const search = ref(props.filters.search);
const method = ref(props.filters.payment_method);

function apply(status = props.filters.status) {
    router.get('/dashboard/orders', { status: status || undefined, payment_method: method.value || undefined, search: search.value || undefined }, { preserveState: true });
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

const when = (iso: string) => new Date(iso).toLocaleString('ar-EG', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const total = Object.values(props.statusCounts).reduce((a, b) => a + Number(b), 0);
const inputCls = 'rounded-md border border-k-200 bg-surface px-2 py-1 text-xs focus:border-c-500 focus:outline-none';
</script>

<template>
    <Head title="الطلبات" />

    <DashboardLayout>
        <div class="flex flex-wrap items-center gap-2">
            <div class="me-auto">
                <h1 class="text-base font-extrabold leading-tight text-k-900">الطلبات</h1>
                <p class="text-[14px] text-k-500">غيّر حالة الطلب مباشرة من عمود "الحالة"</p>
            </div>
            <form class="flex flex-wrap items-center gap-1.5" @submit.prevent="apply()">
                <input v-model="search" type="search" placeholder="رقم الطلب، الاسم أو الهاتف…" :class="[inputCls, 'w-52']" />
                <select v-model="method" :class="inputCls" @change="apply()">
                    <option value="">كل طرق الدفع</option>
                    <option v-for="(label, key) in methodLabels" :key="key" :value="key">{{ label }}</option>
                </select>
                <button type="submit" class="rounded-md bg-kd-800 px-3 py-1 text-xs font-bold text-white hover:bg-kd-900">بحث</button>
            </form>
        </div>

        <div class="flex flex-wrap gap-1.5">
            <button
                type="button"
                :class="['rounded-full px-3 py-1 text-[14px] font-bold', !filters.status ? 'bg-c-500 text-white' : 'bg-surface text-k-600 hover:bg-k-200']"
                @click="apply('')"
            >
                الكل <span class="opacity-70">{{ total }}</span>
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
        </div>

        <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-lg border border-k-200 bg-surface">
            <div class="min-h-0 flex-1 overflow-auto">
                <table class="w-full text-xs">
                    <thead class="sticky top-0 bg-k-50 text-[14px] text-k-500">
                        <tr>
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
                        <tr v-for="o in orders.data" :key="o.id" class="cursor-pointer hover:bg-k-50/70" @click="router.visit(`/dashboard/orders/${o.id}`)">
                            <td class="px-3 py-2 font-mono font-bold text-k-900" dir="ltr">
                                <Link :href="`/dashboard/orders/${o.id}`" class="hover:text-c-700" @click.stop>{{ o.number }}</Link>
                            </td>
                            <td class="px-3 py-2">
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
                            <td colspan="7" class="px-3 py-10 text-center text-k-500">لا توجد طلبات مطابقة.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="orders.total" class="flex flex-wrap items-center justify-between gap-2 border-t border-k-200 bg-k-50 px-3 py-1.5 text-[14px] text-k-500">
                <span>عرض {{ orders.from }}–{{ orders.to }} من {{ orders.total }}</span>
                <nav v-if="orders.links.length > 3" class="flex flex-wrap items-center gap-1" dir="ltr">
                    <template v-for="(l, i) in orders.links" :key="i">
                        <Link v-if="l.url" :href="l.url" preserve-scroll :class="['min-w-6 rounded px-2 py-0.5 text-center font-semibold', l.active ? 'bg-c-500 text-white' : 'text-k-700 hover:bg-k-200']" v-html="l.label" />
                        <span v-else class="min-w-6 px-2 py-0.5 text-center text-k-300" v-html="l.label" />
                    </template>
                </nav>
            </div>
        </div>
    </DashboardLayout>
</template>
