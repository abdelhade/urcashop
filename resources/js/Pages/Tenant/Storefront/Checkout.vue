<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Tabs, { type TabItem } from '@/Components/Tabs.vue';
import { countErrors, firstTabWithErrors, revealFirstInvalid, type ErrorMatcher } from '@/composables/useTabbedForm';
import StorefrontLayout from '@/Layouts/StorefrontLayout.vue';
import type { CartLine } from './Cart.vue';

interface Zone {
    id: number;
    name: string;
    rate: string;
    free_shipping_over: string | null;
    estimated_days: number | null;
}

const props = defineProps<{
    storeSettings: { store_name: string; tagline: string | null; primary_color: string; contact_phone: string | null; contact_email: string | null; currency: string };
    cart: { items: CartLine[]; count: number; subtotal: string };
    notices: string[];
    zones: Zone[];
    paymentMethods: { key: string; label: string }[];
    prefill: { customer_name: string; customer_email: string; customer_phone: string };
    idempotencyKey: string;
    reservationMinutes: number;
}>();

const form = useForm({
    idempotency_key: props.idempotencyKey,
    customer_name: props.prefill.customer_name,
    customer_phone: props.prefill.customer_phone,
    customer_email: props.prefill.customer_email,
    shipping_zone_id: (props.zones.length === 1 ? props.zones[0].id : '') as number | '',
    city: '',
    address_line: '',
    notes: '',
    payment_method: props.paymentMethods[0]?.key ?? '',
});

const tabDefs: { key: string; label: string; matchers: ErrorMatcher[] }[] = [
    { key: 'contact', label: 'بيانات التواصل', matchers: ['customer_name', 'customer_phone', 'customer_email'] },
    { key: 'address', label: 'العنوان والشحن', matchers: ['shipping_zone_id', 'city', 'address_line', 'notes'] },
    { key: 'payment', label: 'الدفع', matchers: ['payment_method'] },
];
const tab = ref('contact');
const formEl = ref<HTMLFormElement | null>(null);
const tabs = computed<TabItem[]>(() => tabDefs.map((t) => ({ key: t.key, label: t.label, errors: countErrors(form.errors, t.matchers) })));

watch(
    () => form.errors,
    (errors) => {
        const key = firstTabWithErrors(errors, tabDefs);
        if (key) tab.value = key;
    },
);

const cartError = computed(() => (form.errors as Record<string, string | undefined>).cart);

const money = (n: number) => n.toFixed(2);
const subtotal = computed(() => Number(props.cart.subtotal));
const zone = computed(() => props.zones.find((z) => z.id === form.shipping_zone_id) ?? null);
// Display only — the server recomputes every amount when the order is placed.
const shipping = computed(() => {
    if (!zone.value) return 0;
    if (zone.value.free_shipping_over !== null && subtotal.value >= Number(zone.value.free_shipping_over)) return 0;
    return Number(zone.value.rate);
});
const total = computed(() => subtotal.value + shipping.value);
const isOnline = computed(() => form.payment_method !== 'cod');

async function submit() {
    if (await revealFirstInvalid(formEl.value, (key) => (tab.value = key))) return;
    form.post('/checkout', { preserveScroll: true });
}

const isDefault = (title: string) => ['', 'افتراضي', 'Default'].includes(title);
const inputCls = 'w-full rounded-lg border border-k-300 bg-surface px-3 py-2 text-sm focus:border-c-500 focus:outline-none';
const labelCls = 'mb-1 block text-xs font-bold text-k-700';
const errCls = 'mt-1 text-xs text-m-600';
</script>

<template>
    <Head :title="`إتمام الطلب — ${storeSettings.store_name}`" />

    <StorefrontLayout :store-settings="storeSettings">
        <div class="mb-4 flex items-center justify-between">
            <h1 class="text-xl font-extrabold text-k-900">إتمام الطلب</h1>
            <Link href="/cart" class="text-xs font-bold text-k-500 hover:text-k-900">← العودة للسلة</Link>
        </div>

        <div v-if="notices.length" class="mb-4 space-y-1 rounded-xl border border-(color:--color-y-300) bg-y-50 px-4 py-3 text-xs font-semibold text-y-900">
            <p v-for="(n, i) in notices" :key="i">• {{ n }}</p>
        </div>
        <div v-if="cartError" class="mb-4 rounded-xl border border-m-200 bg-m-50 px-4 py-3 text-xs font-bold text-m-800">
            {{ cartError }}
        </div>

        <div class="grid items-start gap-5 lg:grid-cols-12">
            <form ref="formEl" novalidate class="overflow-hidden rounded-2xl border border-k-200 bg-surface lg:col-span-8" @submit.prevent="submit">
                <Tabs v-model="tab" :tabs="tabs">
                    <template #contact>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label :class="labelCls">الاسم الكامل</label>
                                <input v-model="form.customer_name" type="text" required autocomplete="name" :class="inputCls" />
                                <p v-if="form.errors.customer_name" :class="errCls">{{ form.errors.customer_name }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">رقم الهاتف</label>
                                <input v-model="form.customer_phone" type="tel" required dir="ltr" autocomplete="tel" placeholder="01xxxxxxxxx" pattern="\+?[0-9\s\-]{7,20}" :class="inputCls" />
                                <p v-if="form.errors.customer_phone" :class="errCls">{{ form.errors.customer_phone }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">البريد الإلكتروني (اختياري)</label>
                                <input v-model="form.customer_email" type="email" dir="ltr" autocomplete="email" :class="inputCls" />
                                <p v-if="form.errors.customer_email" :class="errCls">{{ form.errors.customer_email }}</p>
                            </div>
                        </div>
                    </template>

                    <template #address>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div v-if="zones.length">
                                <label :class="labelCls">منطقة الشحن (المحافظة)</label>
                                <select v-model="form.shipping_zone_id" required :class="inputCls">
                                    <option value="" disabled>— اختر —</option>
                                    <option v-for="z in zones" :key="z.id" :value="z.id">
                                        {{ z.name }} — {{ Number(z.rate) === 0 ? 'شحن مجاني' : `${z.rate} ${storeSettings.currency}` }}
                                    </option>
                                </select>
                                <p v-if="zone?.free_shipping_over" class="mt-1 text-[13px] text-c-700">شحن مجاني للطلبات من {{ zone.free_shipping_over }} {{ storeSettings.currency }}</p>
                                <p v-if="form.errors.shipping_zone_id" :class="errCls">{{ form.errors.shipping_zone_id }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">المدينة / الحي</label>
                                <input v-model="form.city" type="text" autocomplete="address-level2" :class="inputCls" />
                                <p v-if="form.errors.city" :class="errCls">{{ form.errors.city }}</p>
                            </div>
                            <div class="sm:col-span-2">
                                <label :class="labelCls">العنوان بالتفصيل</label>
                                <input v-model="form.address_line" type="text" required autocomplete="street-address" placeholder="الشارع، رقم المبنى، الدور، الشقة" :class="inputCls" />
                                <p v-if="form.errors.address_line" :class="errCls">{{ form.errors.address_line }}</p>
                            </div>
                            <div class="sm:col-span-2">
                                <label :class="labelCls">ملاحظات للمتجر (اختياري)</label>
                                <textarea v-model="form.notes" rows="2" :class="inputCls"></textarea>
                            </div>
                        </div>
                    </template>

                    <template #payment>
                        <div class="space-y-2">
                            <p v-if="!paymentMethods.length" class="rounded-lg bg-m-50 p-3 text-xs font-bold text-m-700">لا توجد طرق دفع مفعّلة في هذا المتجر حاليًا.</p>
                            <label
                                v-for="m in paymentMethods"
                                :key="m.key"
                                :class="[
                                    'flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm font-bold transition',
                                    form.payment_method === m.key ? 'border-c-500 bg-c-50 text-k-900' : 'border-k-200 text-k-700 hover:bg-k-50',
                                ]"
                            >
                                <input v-model="form.payment_method" type="radio" name="payment_method" :value="m.key" required class="text-c-600" />
                                {{ m.label }}
                            </label>
                            <p v-if="form.errors.payment_method" :class="errCls">{{ form.errors.payment_method }}</p>
                            <p v-if="isOnline" class="text-[13px] text-k-500">
                                سيتم تحويلك لصفحة الدفع الآمنة. نحجز لك المنتجات لمدة {{ reservationMinutes }} دقيقة حتى يكتمل الدفع.
                            </p>
                        </div>
                    </template>

                    <template #footer="{ prev, next, isFirst, isLast }">
                        <div class="flex items-center justify-between gap-2">
                            <button v-if="!isFirst" type="button" class="rounded-lg border border-k-300 bg-surface px-4 py-2 text-xs font-bold text-k-700 hover:bg-k-100" @click="prev">→ السابق</button>
                            <span v-else></span>
                            <button v-if="!isLast" type="button" class="rounded-lg bg-kd-800 px-5 py-2 text-xs font-bold text-white hover:bg-kd-900" @click="next">التالي ←</button>
                            <button
                                v-else
                                type="submit"
                                :disabled="form.processing || !paymentMethods.length"
                                class="rounded-lg px-6 py-2 text-sm font-extrabold text-white shadow-md disabled:opacity-50"
                                :style="{ backgroundColor: storeSettings.primary_color || '#00aeef' }"
                            >
                                {{ form.processing ? 'جاري إنشاء الطلب...' : isOnline ? `ادفع ${money(total)} ${storeSettings.currency}` : 'تأكيد الطلب' }}
                            </button>
                        </div>
                    </template>
                </Tabs>
            </form>

            <aside class="space-y-3 rounded-2xl border border-k-200 bg-surface p-4 lg:col-span-4">
                <h2 class="text-sm font-extrabold text-k-900">ملخص الطلب</h2>
                <ul class="max-h-64 space-y-2 overflow-y-auto">
                    <li v-for="line in cart.items" :key="line.id" class="flex items-center justify-between gap-2 text-xs">
                        <span class="min-w-0 truncate text-k-700">
                            {{ line.product_name }}<template v-if="!isDefault(line.variant_title)"> — {{ line.variant_title }}</template>
                            <span class="text-k-400">× {{ line.quantity }}</span>
                        </span>
                        <span class="shrink-0 font-bold tabular-nums">{{ line.line_total }}</span>
                    </li>
                </ul>
                <div class="space-y-1.5 border-t border-k-100 pt-3 text-xs text-k-600">
                    <div class="flex justify-between"><span>الإجمالي الفرعي</span><span class="font-bold tabular-nums">{{ money(subtotal) }}</span></div>
                    <div class="flex justify-between">
                        <span>الشحن</span>
                        <span class="font-bold tabular-nums">
                            <template v-if="zones.length && !zone">اختر المنطقة</template>
                            <template v-else-if="shipping === 0">مجاني</template>
                            <template v-else>{{ money(shipping) }}</template>
                        </span>
                    </div>
                </div>
                <div class="flex justify-between border-t border-k-100 pt-3 text-base font-extrabold text-k-900">
                    <span>الإجمالي</span>
                    <span class="tabular-nums">{{ money(total) }} {{ storeSettings.currency }}</span>
                </div>
            </aside>
        </div>
    </StorefrontLayout>
</template>
