<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import StorefrontLayout from '@/Layouts/StorefrontLayout.vue';

interface OrderState {
    number: string;
    token: string;
    status: string;
    status_label: string;
    payment_status: string;
    reserved_until: string | null;
}

const props = defineProps<{
    storeSettings: { store_name: string; tagline: string | null; primary_color: string; contact_phone: string | null; contact_email: string | null; currency: string };
    order: OrderState & {
        customer_name: string;
        customer_phone: string;
        shipping_zone_name: string | null;
        city: string | null;
        address_line: string;
        payment_method: string;
        payment_method_label: string;
        currency: string;
        subtotal: string;
        shipping: string;
        discount: string;
        total: string;
        created_at: string;
        payment_url: string | null;
        items: { id: number; product_name: string; variant_title: string; sku: string; image: string | null; quantity: number; unit_price: string; line_total: string }[];
        history: { to_status: string; label: string; note: string | null; at: string }[];
    };
}>();

const state = ref<OrderState>({ ...props.order });
const now = ref(Date.now());
const returnedFromGateway = new URLSearchParams(window.location.search).get('payment');

const STEPS = [
    { key: 'placed', label: 'تم الطلب' },
    { key: 'confirmed', label: 'مؤكد' },
    { key: 'processing', label: 'قيد التجهيز' },
    { key: 'shipped', label: 'تم الشحن' },
    { key: 'delivered', label: 'تم التسليم' },
];
const STEP_INDEX: Record<string, number> = { pending_payment: 0, pending: 0, confirmed: 1, processing: 2, shipped: 3, delivered: 4 };
const stepIndex = computed(() => STEP_INDEX[state.value.status] ?? -1);
const isCancelled = computed(() => ['cancelled', 'refunded'].includes(state.value.status));
const awaitingPayment = computed(() => state.value.status === 'pending_payment');

const secondsLeft = computed(() => {
    if (!state.value.reserved_until) return 0;
    return Math.max(0, Math.floor((new Date(state.value.reserved_until).getTime() - now.value) / 1000));
});
const countdown = computed(() => `${Math.floor(secondsLeft.value / 60)}:${String(secondsLeft.value % 60).padStart(2, '0')}`);

let poll: ReturnType<typeof setInterval> | null = null;
let tick: ReturnType<typeof setInterval> | null = null;

async function refreshStatus() {
    try {
        const { data } = await axios.get<OrderState>(`/orders/${state.value.token}/status`);
        const changed = data.status !== state.value.status;
        state.value = data;
        if (changed) {
            router.reload({ only: ['order'] });
        }
        if (data.status !== 'pending_payment') stopPolling();
    } catch {
        // Network blip: keep polling.
    }
}

function stopPolling() {
    if (poll) clearInterval(poll);
    if (tick) clearInterval(tick);
    poll = tick = null;
}

onMounted(() => {
    if (awaitingPayment.value) {
        poll = setInterval(refreshStatus, 3000);
        tick = setInterval(() => (now.value = Date.now()), 1000);
    }
});
onBeforeUnmount(stopPolling);

const when = (iso: string) => new Date(iso).toLocaleString('ar-EG', { dateStyle: 'medium', timeStyle: 'short' });
const isDefault = (title: string) => ['', 'افتراضي', 'Default'].includes(title);
</script>

<template>
    <Head :title="`الطلب ${state.number} — ${storeSettings.store_name}`" />

    <StorefrontLayout :store-settings="storeSettings">
        <div class="mx-auto max-w-4xl space-y-4">
            <!-- Header -->
            <div class="rounded-2xl border border-k-200 bg-surface p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-xs text-k-500">رقم الطلب</p>
                        <h1 class="text-2xl font-extrabold text-k-900" dir="ltr">{{ state.number }}</h1>
                        <p class="mt-1 text-xs text-k-500">{{ when(order.created_at) }}</p>
                    </div>
                    <span
                        :class="[
                            'rounded-full px-3 py-1 text-xs font-extrabold',
                            isCancelled ? 'bg-m-100 text-m-700' : awaitingPayment ? 'bg-y-100 text-y-800' : 'bg-c-100 text-c-800',
                        ]"
                    >
                        {{ state.status_label }}
                    </span>
                </div>

                <p v-if="!awaitingPayment && !isCancelled" class="mt-3 text-sm font-semibold text-c-800">
                    شكرًا {{ order.customer_name }}! تم استلام طلبك<template v-if="order.payment_method === 'cod'"> وستدفع عند الاستلام</template>. احتفظ بهذا الرابط لمتابعة حالة الطلب.
                </p>

                <!-- Awaiting webhook -->
                <div v-if="awaitingPayment" class="mt-4 rounded-xl border border-(color:--color-y-300) bg-y-50 p-4 text-sm">
                    <p class="font-extrabold text-y-900">
                        {{ returnedFromGateway === 'return' ? 'جاري التأكد من الدفع مع البوابة…' : 'الطلب بانتظار الدفع' }}
                    </p>
                    <p class="mt-1 text-xs text-y-900">
                        الصفحة تتحدث تلقائيًا فور وصول تأكيد البوابة. المنتجات محجوزة لك لمدة
                        <strong dir="ltr" class="tabular-nums">{{ countdown }}</strong>.
                    </p>
                    <a
                        v-if="order.payment_url && secondsLeft > 0"
                        :href="order.payment_url"
                        class="mt-3 inline-block rounded-lg px-4 py-2 text-xs font-bold text-white"
                        :style="{ backgroundColor: storeSettings.primary_color || '#00aeef' }"
                    >
                        إكمال الدفع الآن
                    </a>
                </div>

                <p v-if="isCancelled" class="mt-3 rounded-xl bg-m-50 p-3 text-xs font-semibold text-m-800">
                    {{ order.history[order.history.length - 1]?.note || 'تم إلغاء هذا الطلب.' }}
                </p>

                <!-- Progress -->
                <ol v-if="!isCancelled" class="mt-5 grid grid-cols-5 gap-1">
                    <li v-for="(s, i) in STEPS" :key="s.key" class="text-center">
                        <div :class="['h-1.5 rounded-full', i <= stepIndex ? 'bg-c-500' : 'bg-k-200']"></div>
                        <div :class="['mt-1.5 text-[13px] font-bold', i <= stepIndex ? 'text-k-900' : 'text-k-400']">{{ s.label }}</div>
                    </li>
                </ol>
            </div>

            <div class="grid gap-4 md:grid-cols-5">
                <!-- Items -->
                <div class="rounded-2xl border border-k-200 bg-surface p-4 md:col-span-3">
                    <h2 class="mb-2 text-sm font-extrabold text-k-900">المنتجات</h2>
                    <ul class="divide-y divide-k-100">
                        <li v-for="item in order.items" :key="item.id" class="flex items-center gap-3 py-2">
                            <div class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-k-100 text-[11px] text-k-400">
                                <img v-if="item.image" :src="item.image" :alt="item.product_name" class="size-full object-contain" />
                                <span v-else>صورة</span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-bold text-k-900">{{ item.product_name }}</div>
                                <div class="text-[13px] text-k-500">
                                    <template v-if="!isDefault(item.variant_title)">{{ item.variant_title }} · </template>{{ item.unit_price }} × {{ item.quantity }}
                                </div>
                            </div>
                            <div class="text-sm font-extrabold tabular-nums">{{ item.line_total }}</div>
                        </li>
                    </ul>
                    <div class="mt-2 space-y-1 border-t border-k-100 pt-2 text-xs text-k-600">
                        <div class="flex justify-between"><span>الإجمالي الفرعي</span><span class="tabular-nums">{{ order.subtotal }}</span></div>
                        <div class="flex justify-between"><span>الشحن</span><span class="tabular-nums">{{ Number(order.shipping) === 0 ? 'مجاني' : order.shipping }}</span></div>
                        <div class="flex justify-between pt-1 text-sm font-extrabold text-k-900">
                            <span>الإجمالي</span><span class="tabular-nums">{{ order.total }} {{ order.currency }}</span>
                        </div>
                    </div>
                </div>

                <!-- Delivery & payment -->
                <div class="space-y-4 md:col-span-2">
                    <div class="rounded-2xl border border-k-200 bg-surface p-4 text-xs text-k-700">
                        <h2 class="mb-2 text-sm font-extrabold text-k-900">التوصيل</h2>
                        <p class="font-bold">{{ order.customer_name }}</p>
                        <p dir="ltr" class="text-end">{{ order.customer_phone }}</p>
                        <p class="mt-1">{{ [order.shipping_zone_name, order.city].filter(Boolean).join(' — ') }}</p>
                        <p>{{ order.address_line }}</p>
                    </div>
                    <div class="rounded-2xl border border-k-200 bg-surface p-4 text-xs text-k-700">
                        <h2 class="mb-2 text-sm font-extrabold text-k-900">الدفع</h2>
                        <p>{{ order.payment_method_label }}</p>
                        <p class="mt-1 font-bold" :class="state.payment_status === 'paid' ? 'text-c-700' : 'text-k-500'">
                            {{ state.payment_status === 'paid' ? 'مدفوع' : state.payment_status === 'failed' ? 'فشل الدفع' : 'غير مدفوع بعد' }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Timeline -->
            <div class="rounded-2xl border border-k-200 bg-surface p-4">
                <h2 class="mb-2 text-sm font-extrabold text-k-900">سجل الطلب</h2>
                <ol class="space-y-2">
                    <li v-for="(h, i) in order.history" :key="i" class="flex items-start gap-2 text-xs">
                        <span class="mt-1 size-2 shrink-0 rounded-full bg-c-500"></span>
                        <div>
                            <span class="font-bold text-k-900">{{ h.label }}</span>
                            <span class="text-k-400"> · {{ when(h.at) }}</span>
                            <p v-if="h.note" class="text-k-500">{{ h.note }}</p>
                        </div>
                    </li>
                </ol>
            </div>

            <div class="text-center">
                <Link href="/" class="text-xs font-bold text-k-500 hover:text-k-900">← العودة للمتجر</Link>
            </div>
        </div>
    </StorefrontLayout>
</template>
