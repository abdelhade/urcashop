<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { orderStatusClass, paymentStatusLabel } from '@/composables/useOrderStatus';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';

const props = defineProps<{
    statusLabels: Record<string, string>;
    customerDataLocked?: boolean;
    lockReason?: string | null;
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
        items: { id: number; product_variant_id: number | null; product_name: string; variant_title: string; sku: string; image_url?: string | null; quantity: number; unit_price: string; line_total: string }[];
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
const inputCls = 'w-full rounded-md border border-k-300 bg-surface px-2 py-1 text-xs focus:border-c-500 focus:outline-none';
const numCls = 'w-20 rounded-md border border-k-300 bg-surface px-1.5 py-0.5 text-end text-xs tabular-nums focus:border-c-500 focus:outline-none';
const PAYMENT_STATUSES = ['unpaid', 'pending', 'paid', 'failed'];

const editing = ref(false);

function buildForm() {
    const o = props.order;
    return {
        status: o.status,
        note: '',
        payment_status: o.payment_status || 'unpaid',
        customer_name: o.customer_name,
        customer_phone: o.customer_phone,
        customer_email: o.customer_email ?? '',
        shipping_zone_name: o.shipping_zone_name ?? '',
        city: o.city ?? '',
        address_line: o.address_line,
        notes: o.notes ?? '',
        shipping: o.shipping,
        discount: o.discount,
        items: o.items.map((i) => ({ id: i.id, quantity: i.quantity, unit_price: i.unit_price })),
    };
}

const form = useForm(buildForm());

function startEdit() {
    form.defaults(buildForm()).reset();
    form.clearErrors();
    editing.value = true;
}

function cancelEdit() {
    form.defaults(buildForm()).reset();
    form.clearErrors();
    editing.value = false;
}

const lineTotal = (idx: number) => (Number(form.items[idx].quantity || 0) * Number(form.items[idx].unit_price || 0)).toFixed(2);
const editSubtotal = computed(() => form.items.reduce((sum, i) => sum + Number(i.quantity || 0) * Number(i.unit_price || 0), 0));
const editTotal = computed(() => Math.max(0, editSubtotal.value - Number(form.discount || 0) + Number(form.shipping || 0)));

function save() {
    const removing = form.items.filter((i) => Number(i.quantity) === 0).length;
    if (removing && !confirm(`سيتم حذف ${removing} منتج من الطلب وإرجاع كمياتها للمخزون. متابعة؟`)) {
        return;
    }
    form.put(`/dashboard/orders/${props.order.id}`, {
        preserveScroll: true,
        onSuccess: (page) => {
            // A business-rule failure (e.g. out of stock) comes back as a flash error: stay in edit mode.
            const flash = (page.props as { flash?: { error?: string | null } }).flash;
            if (!flash?.error) {
                editing.value = false;
            }
        },
    });
}
</script>

<template>
    <Head :title="`الطلب ${order.number}`" />

    <DashboardLayout>
        <div class="flex flex-wrap items-center gap-2">
            <Link href="/dashboard/orders" class="text-xs font-bold text-k-500 hover:text-k-900">→ الطلبات</Link>
            <h1 class="text-base font-extrabold text-k-900" dir="ltr">{{ order.number }}</h1>
            <span :class="['rounded-full px-2 py-0.5 text-[13px] font-bold', orderStatusClass(order.status)]">{{ order.status_label }}</span>
            <span class="text-[14px] text-k-500">{{ when(order.created_at) }}</span>
            <div class="ms-auto flex items-center gap-1.5">
                <a :href="`/orders/${order.token}`" target="_blank" class="rounded-md border border-k-200 bg-surface px-3 py-1 text-[14px] font-bold text-k-700 hover:bg-k-50">
                    صفحة العميل ↗
                </a>
                <button v-if="!editing && !customerDataLocked" type="button" class="rounded-md bg-c-500 px-3 py-1 text-[14px] font-bold text-white hover:bg-c-600" @click="startEdit">
                    تعديل الطلب
                </button>
                <template v-else>
                    <button type="button" class="rounded-md border border-k-300 bg-surface px-3 py-1 text-[14px] font-bold text-k-700 hover:bg-k-50" :disabled="form.processing" @click="cancelEdit">
                        إلغاء
                    </button>
                    <button type="button" class="rounded-md bg-c-500 px-3 py-1 text-[14px] font-bold text-white hover:bg-c-600 disabled:opacity-60" :disabled="form.processing" @click="save">
                        {{ form.processing ? 'جاري الحفظ...' : 'حفظ التعديلات' }}
                    </button>
                </template>
            </div>
        </div>

        <div v-if="customerDataLocked" class="flex flex-wrap items-center gap-2 rounded-lg border border-y-300 bg-y-50 px-3 py-2 text-xs font-semibold text-y-900">
            <span>{{ lockReason }} بيانات العميل مخفية ولا يمكن تعديل الطلب لحد التسوية.</span>
            <Link href="/dashboard/billing" class="ms-auto rounded bg-y-500 px-2 py-0.5 font-bold text-kd-900 hover:bg-y-400">الباقة والفوترة</Link>
        </div>

        <div v-if="editing" :class="[card, 'grid gap-3 sm:grid-cols-3']">
            <div>
                <label class="mb-1 block text-xs font-bold text-k-700">حالة الطلب (أي حالة)</label>
                <select v-model="form.status" :class="inputCls">
                    <option v-for="(label, key) in statusLabels" :key="key" :value="key">{{ label }}</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="mb-1 block text-xs font-bold text-k-700">ملاحظة على تغيير الحالة (اختياري)</label>
                <input v-model="form.note" type="text" maxlength="500" :class="inputCls" />
            </div>
            <p class="text-[14px] text-k-500 sm:col-span-3">
                الإلغاء يُرجع الكميات للمخزون، وإعادة فتح طلب ملغي تخصمها مرة أخرى. تغيير كمية منتج يعدّل المخزون المحجوز بالفرق. اجعل الكمية 0 لحذف المنتج من الطلب.
            </p>
            <p v-for="(msg, key) in form.errors" :key="key" class="text-xs text-m-600 sm:col-span-3">{{ msg }}</p>
        </div>

        <div class="grid min-h-0 flex-1 content-start items-start gap-3 overflow-auto lg:grid-cols-3">
            <div class="space-y-3 lg:col-span-2">
                <div :class="card">
                    <h2 :class="h2">المنتجات</h2>
                    <table class="w-full text-xs">
                        <thead class="text-[14px] text-k-500">
                            <tr>
                                <th class="py-1 text-start font-semibold">المنتج</th>
                                <th class="py-1 text-start font-semibold">SKU</th>
                                <th class="py-1 text-end font-semibold">السعر</th>
                                <th class="py-1 text-end font-semibold">الكمية</th>
                                <th class="py-1 text-end font-semibold">الإجمالي</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-k-100">
                            <tr v-for="(item, idx) in order.items" :key="item.id" :class="editing && Number(form.items[idx]?.quantity) === 0 ? 'opacity-50 line-through' : ''">
                                <td class="py-1.5">
                                    <div class="flex items-center gap-2.5">
                                        <img
                                            v-if="item.image_url"
                                            :src="item.image_url"
                                            :alt="item.product_name"
                                            class="size-11 shrink-0 rounded-md border border-k-200 object-cover"
                                        />
                                        <div
                                            v-else
                                            class="flex size-11 shrink-0 items-center justify-center rounded-md border border-k-200 bg-k-50 text-[11px] font-bold text-k-400"
                                        >
                                            —
                                        </div>
                                        <div>
                                            <span class="font-semibold text-k-900">{{ item.product_name }}</span>
                                            <span v-if="!isDefault(item.variant_title)" class="text-k-500"> · {{ item.variant_title }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-1.5 font-mono text-[14px] text-k-500" dir="ltr">{{ item.sku }}</td>
                                <template v-if="editing">
                                    <td class="py-1.5 text-end"><input v-model="form.items[idx].unit_price" type="number" min="0" step="0.01" :class="numCls" /></td>
                                    <td class="py-1.5 text-end"><input v-model="form.items[idx].quantity" type="number" min="0" step="1" :class="[numCls, 'w-16']" /></td>
                                    <td class="py-1.5 text-end font-bold tabular-nums">{{ lineTotal(idx) }}</td>
                                </template>
                                <template v-else>
                                    <td class="py-1.5 text-end tabular-nums">{{ item.unit_price }}</td>
                                    <td class="py-1.5 text-end tabular-nums">{{ item.quantity }}</td>
                                    <td class="py-1.5 text-end font-bold tabular-nums">{{ item.line_total }}</td>
                                </template>
                            </tr>
                        </tbody>
                    </table>
                    <div v-if="editing" class="mt-2 ms-auto w-64 space-y-1 border-t border-k-100 pt-2 text-xs text-k-600">
                        <div class="flex justify-between"><span>الفرعي</span><span class="tabular-nums">{{ editSubtotal.toFixed(2) }}</span></div>
                        <div class="flex items-center justify-between gap-2"><span>الخصم</span><input v-model="form.discount" type="number" min="0" step="0.01" :class="numCls" /></div>
                        <div class="flex items-center justify-between gap-2"><span>الشحن</span><input v-model="form.shipping" type="number" min="0" step="0.01" :class="numCls" /></div>
                        <div class="flex justify-between text-sm font-extrabold text-k-900"><span>الإجمالي</span><span class="tabular-nums">{{ editTotal.toFixed(2) }} {{ order.currency }}</span></div>
                    </div>
                    <div v-else class="mt-2 ms-auto w-56 space-y-0.5 border-t border-k-100 pt-2 text-xs text-k-600">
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
                                <span class="text-[14px] text-k-400"> · {{ when(h.at) }}<template v-if="h.user"> · {{ h.user }}</template></span>
                                <p v-if="h.note" class="text-[14px] text-k-500">{{ h.note }}</p>
                            </div>
                        </li>
                    </ol>
                </div>
            </div>

            <div class="space-y-3">
                <div :class="card">
                    <h2 :class="h2">العميل والتوصيل</h2>
                    <div v-if="editing" class="space-y-2 text-xs">
                        <div><label class="mb-0.5 block font-bold text-k-700">الاسم</label><input v-model="form.customer_name" type="text" :class="inputCls" /></div>
                        <div><label class="mb-0.5 block font-bold text-k-700">الهاتف</label><input v-model="form.customer_phone" type="text" dir="ltr" :class="inputCls" /></div>
                        <div><label class="mb-0.5 block font-bold text-k-700">البريد</label><input v-model="form.customer_email" type="email" dir="ltr" :class="inputCls" /></div>
                        <div class="grid grid-cols-2 gap-2">
                            <div><label class="mb-0.5 block font-bold text-k-700">منطقة الشحن</label><input v-model="form.shipping_zone_name" type="text" :class="inputCls" /></div>
                            <div><label class="mb-0.5 block font-bold text-k-700">المدينة</label><input v-model="form.city" type="text" :class="inputCls" /></div>
                        </div>
                        <div><label class="mb-0.5 block font-bold text-k-700">العنوان</label><textarea v-model="form.address_line" rows="2" :class="inputCls"></textarea></div>
                        <div><label class="mb-0.5 block font-bold text-k-700">ملاحظات</label><textarea v-model="form.notes" rows="2" :class="inputCls"></textarea></div>
                    </div>
                    <dl v-else class="space-y-1 text-xs">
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
                    <div class="mb-2 flex items-center justify-between gap-2 text-xs">
                        <span>{{ order.payment_method_label }}</span>
                        <select v-if="editing" v-model="form.payment_status" :class="[inputCls, 'w-auto']">
                            <option v-for="s in PAYMENT_STATUSES" :key="s" :value="s">{{ s === 'unpaid' ? 'غير مدفوع' : paymentStatusLabel(s) }}</option>
                        </select>
                        <span v-else :class="['font-bold', order.payment_status === 'paid' ? 'text-c-700' : 'text-k-500']">{{ paymentStatusLabel(order.payment_status) }}</span>
                    </div>
                    <ul class="space-y-1.5">
                        <li v-for="p in order.payments" :key="p.id" class="rounded-md bg-k-50 p-2 text-[14px]">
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
                    <ul class="space-y-1 text-[14px]">
                        <li v-for="r in order.reservations" :key="r.id" class="flex justify-between">
                            <span class="text-k-600"><span class="font-mono" dir="ltr">{{ skuFor(r.product_variant_id) }}</span> × {{ r.quantity }}</span>
                            <span class="font-bold">{{ RESERVATION_LABELS[r.status] ?? r.status }}</span>
                        </li>
                    </ul>
                    <p v-if="order.status === 'pending_payment' && order.reserved_until" class="mt-1.5 text-[14px] text-y-800">ينتهي الحجز {{ when(order.reserved_until) }}</p>
                </div>
            </div>
        </div>
    </DashboardLayout>
</template>
