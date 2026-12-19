<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { orderStatusClass, paymentStatusLabel } from '@/composables/useOrderStatus';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';

const props = defineProps<{
    order: {
        id: number;
        number: string;
        token: string;
        status: string;
        status_label: string;
        payment_method: string;
        payment_method_label: string;
        payment_status: string;
        customer_name: string;
        customer_phone: string;
        customer_email: string | null;
        shipping_zone_name: string | null;
        city: string | null;
        address_line: string;
        notes: string | null;
        currency: string;
        subtotal: string;
        discount: string;
        shipping: string;
        total: string;
        reserved_until: string | null;
        paid_at: string | null;
        created_at: string;
        items: { id: number; product_variant_id: number | null; product_name: string; variant_title: string; sku: string; quantity: number; unit_price: string; line_total: string }[];
        reservations: { id: number; product_variant_id: number; quantity: number; status: string }[];
        history: { id: number; from: string | null; to: string; note: string | null; user: string | null; at: string }[];
        payments: { id: number; gateway: string; reference: string | null; status: string; amount: string; paid_at: string | null; created_at: string }[];
    };
}>();

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('ar-EG', { dateStyle: 'medium', timeStyle: 'short' }) : '—');
const isDefault = (title: string) => ['', 'افتراضي', 'Default'].includes(title);
const skuFor = (variantId: number) => props.order.items.find((i) => i.product_variant_id === variantId)?.sku ?? `#${variantId}`;
const RESERVATION_LABELS: Record<string, string> = { active: 'محجوز', committed: 'معتمد', released: 'محرر' };
const card = 'rounded-lg border border-k-200 bg-surface p-3';
const h2 = 'mb-2 text-xs font-extrabold text-k-900';
</script>

<template>
    <Head :title="`الطلب ${order.number}`" />

    <DashboardLayout>
        <div class="flex flex-wrap items-center gap-2">
            <Link href="/dashboard/orders" class="text-xs font-bold text-k-500 hover:text-k-900">→ الطلبات</Link>
            <h1 class="text-base font-extrabold text-k-900" dir="ltr">{{ order.number }}</h1>
            <span :class="['rounded-full px-2 py-0.5 text-[12px] font-bold', orderStatusClass(order.status)]">{{ order.status_label }}</span>
            <span class="text-[13px] text-k-500">{{ when(order.created_at) }}</span>
            <a :href="`/orders/${order.token}`" target="_blank" class="ms-auto rounded-md border border-k-200 bg-surface px-3 py-1 text-[13px] font-bold text-k-700 hover:bg-k-50">
                صفحة العميل ↗
            </a>
        </div>

        <div class="grid min-h-0 flex-1 content-start items-start gap-3 overflow-auto lg:grid-cols-3">
            <div class="space-y-3 lg:col-span-2">
                <div :class="card">
                    <h2 :class="h2">المنتجات</h2>
                    <table class="w-full text-xs">
                        <thead class="text-[13px] text-k-500">
                            <tr>
                                <th class="py-1 text-start font-semibold">المنتج</th>
                                <th class="py-1 text-start font-semibold">SKU</th>
                                <th class="py-1 text-end font-semibold">السعر</th>
                                <th class="py-1 text-end font-semibold">الكمية</th>
                                <th class="py-1 text-end font-semibold">الإجمالي</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-k-100">
                            <tr v-for="item in order.items" :key="item.id">
                                <td class="py-1.5">
                                    <span class="font-semibold text-k-900">{{ item.product_name }}</span>
                                    <span v-if="!isDefault(item.variant_title)" class="text-k-500"> · {{ item.variant_title }}</span>
                                </td>
                                <td class="py-1.5 font-mono text-[13px] text-k-500" dir="ltr">{{ item.sku }}</td>
                                <td class="py-1.5 text-end tabular-nums">{{ item.unit_price }}</td>
                                <td class="py-1.5 text-end tabular-nums">{{ item.quantity }}</td>
                                <td class="py-1.5 text-end font-bold tabular-nums">{{ item.line_total }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="mt-2 ms-auto w-56 space-y-0.5 border-t border-k-100 pt-2 text-xs text-k-600">
                        <div class="flex justify-between"><span>الفرعي</span><span class="tabular-nums">{{ order.subtotal }}</span></div>
                        <div v-if="Number(order.discount) > 0" class="flex justify-between"><span>الخصم</span><span class="tabular-nums">-{{ order.discount }}</span></div>
                        <div class="flex justify-between"><span>الشحن</span><span class="tabular-nums">{{ order.shipping }}</span></div>
                        <div class="flex justify-between text-sm font-extrabold text-k-900"><span>الإجمالي</span><span class="tabular-nums">{{ order.total }} {{ order.currency }}</span></div>
                    </div>
                </div>

                <div :class="card">
                    <h2 :class="h2">سجل الحالة</h2>
                    <ol class="space-y-1.5">
                        <li v-for="h in order.history" :key="h.id" class="flex items-start gap-2 text-xs">
                            <span class="mt-1 size-2 shrink-0 rounded-full bg-c-500"></span>
                            <div>
                                <span v-if="h.from" class="text-k-500">{{ h.from }} ← </span>
                                <span class="font-bold text-k-900">{{ h.to }}</span>
                                <span class="text-[13px] text-k-400"> · {{ when(h.at) }}<template v-if="h.user"> · {{ h.user }}</template></span>
                                <p v-if="h.note" class="text-[13px] text-k-500">{{ h.note }}</p>
                            </div>
                        </li>
                    </ol>
                </div>
            </div>

            <div class="space-y-3">
                <div :class="card">
                    <h2 :class="h2">العميل والتوصيل</h2>
                    <dl class="space-y-1 text-xs">
                        <div class="flex justify-between gap-2"><dt class="text-k-500">الاسم</dt><dd class="font-semibold">{{ order.customer_name }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-k-500">الهاتف</dt><dd dir="ltr">{{ order.customer_phone }}</dd></div>
                        <div v-if="order.customer_email" class="flex justify-between gap-2"><dt class="text-k-500">البريد</dt><dd dir="ltr" class="truncate">{{ order.customer_email }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-k-500">المنطقة</dt><dd>{{ [order.shipping_zone_name, order.city].filter(Boolean).join(' — ') || '—' }}</dd></div>
                        <div><dt class="text-k-500">العنوان</dt><dd class="mt-0.5">{{ order.address_line }}</dd></div>
                        <div v-if="order.notes"><dt class="text-k-500">ملاحظات</dt><dd class="mt-0.5 rounded bg-y-50 p-1.5">{{ order.notes }}</dd></div>
                    </dl>
                </div>

                <div :class="card">
                    <h2 :class="h2">الدفع</h2>
                    <div class="mb-2 flex items-center justify-between text-xs">
                        <span>{{ order.payment_method_label }}</span>
                        <span :class="['font-bold', order.payment_status === 'paid' ? 'text-c-700' : 'text-k-500']">{{ paymentStatusLabel(order.payment_status) }}</span>
                    </div>
                    <ul class="space-y-1.5">
                        <li v-for="p in order.payments" :key="p.id" class="rounded-md bg-k-50 p-2 text-[13px]">
                            <div class="flex justify-between">
                                <span class="font-bold uppercase">{{ p.gateway }}</span>
                                <span :class="p.status === 'paid' ? 'font-bold text-c-700' : p.status === 'failed' ? 'font-bold text-m-600' : 'text-k-500'">{{ paymentStatusLabel(p.status) }}</span>
                            </div>
                            <div class="flex justify-between text-k-500">
                                <span class="truncate font-mono" dir="ltr">{{ p.reference || '—' }}</span>
                                <span class="tabular-nums">{{ p.amount }}</span>
                            </div>
                            <div v-if="p.paid_at" class="text-k-400">{{ when(p.paid_at) }}</div>
                        </li>
                    </ul>
                </div>

                <div v-if="order.reservations.length" :class="card">
                    <h2 :class="h2">حجز المخزون</h2>
                    <ul class="space-y-1 text-[13px]">
                        <li v-for="r in order.reservations" :key="r.id" class="flex justify-between">
                            <span class="text-k-600"><span class="font-mono" dir="ltr">{{ skuFor(r.product_variant_id) }}</span> × {{ r.quantity }}</span>
                            <span class="font-bold">{{ RESERVATION_LABELS[r.status] ?? r.status }}</span>
                        </li>
                    </ul>
                    <p v-if="order.status === 'pending_payment' && order.reserved_until" class="mt-1.5 text-[13px] text-y-800">ينتهي الحجز {{ when(order.reserved_until) }}</p>
                </div>
            </div>
        </div>
    </DashboardLayout>
</template>
