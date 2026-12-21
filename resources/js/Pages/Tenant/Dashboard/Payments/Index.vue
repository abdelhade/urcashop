<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Tabs, { type TabItem } from '@/Components/Tabs.vue';
import { countErrors, firstTabWithErrors, type ErrorMatcher } from '@/composables/useTabbedForm';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';

type SecretField = 'stripe_secret_key' | 'stripe_webhook_secret' | 'paymob_api_key' | 'paymob_hmac_secret';

const props = defineProps<{
    settings: {
        cod_enabled: boolean;
        stripe_enabled: boolean;
        paymob_enabled: boolean;
        paymob_integration_id: string | null;
        paymob_iframe_id: string | null;
        has: Record<SecretField, boolean>;
    };
    gatewaysAllowed: boolean;
    webhookUrls: { stripe: string; paymob: string };
}>();

const form = useForm({
    cod_enabled: props.settings.cod_enabled,
    stripe_enabled: props.settings.stripe_enabled,
    stripe_secret_key: '',
    stripe_webhook_secret: '',
    paymob_enabled: props.settings.paymob_enabled,
    paymob_api_key: '',
    paymob_integration_id: props.settings.paymob_integration_id ?? '',
    paymob_iframe_id: props.settings.paymob_iframe_id ?? '',
    paymob_hmac_secret: '',
});

const tabDefs: { key: string; label: string; matchers: ErrorMatcher[] }[] = [
    { key: 'cod', label: 'الدفع عند الاستلام', matchers: ['cod_enabled'] },
    { key: 'stripe', label: 'Stripe', matchers: [/^stripe_/] },
    { key: 'paymob', label: 'Paymob', matchers: [/^paymob_/] },
];
const tab = ref('cod');
const tabs = computed<TabItem[]>(() => tabDefs.map((t) => ({ key: t.key, label: t.label, errors: countErrors(form.errors, t.matchers) })));
watch(
    () => form.errors,
    (errors) => {
        const key = firstTabWithErrors(errors, tabDefs);
        if (key) tab.value = key;
    },
);

function submit() {
    form.put('/dashboard/payments', {
        preserveScroll: true,
        onSuccess: () => form.reset('stripe_secret_key', 'stripe_webhook_secret', 'paymob_api_key', 'paymob_hmac_secret'),
    });
}

const copied = ref<string | null>(null);
async function copy(text: string) {
    await navigator.clipboard?.writeText(text);
    copied.value = text;
    setTimeout(() => (copied.value = null), 1500);
}

const secretPlaceholder = (field: SecretField, fallback: string) => (props.settings.has[field] ? '•••••••• محفوظ — اتركه فارغًا للإبقاء عليه' : fallback);

const enabledCount = computed(() => [form.cod_enabled, form.stripe_enabled, form.paymob_enabled].filter(Boolean).length);

const inputCls = 'w-full rounded-md border border-k-300 bg-surface px-2.5 py-1.5 text-xs focus:border-c-500 focus:outline-none disabled:bg-k-100 disabled:text-k-400';
const labelCls = 'mb-1 block text-[14px] font-bold text-k-700';
const errCls = 'mt-0.5 text-[14px] text-m-600';
const hintCls = 'mt-0.5 text-[14px] text-k-400';
const toggleCls = 'flex items-center justify-between gap-3 rounded-lg border border-k-200 bg-k-50 px-3 py-2.5';
</script>

<template>
    <Head title="طرق الدفع" />

    <DashboardLayout>
        <div class="flex flex-wrap items-end gap-2">
            <div class="me-auto">
                <h1 class="text-base font-extrabold text-k-900">طرق الدفع</h1>
                <p class="mt-0.5 text-xs text-k-500">المفاتيح السرية تُحفظ مشفرة ولا تُعرض مرة أخرى. تأكيد الدفع يتم فقط عبر الـ Webhook الموقّع.</p>
            </div>
            <span class="rounded-full bg-c-50 px-3 py-1 text-[14px] font-bold text-c-700">{{ enabledCount }} مفعّلة</span>
        </div>

        <div
            v-if="!gatewaysAllowed"
            class="rounded-lg border border-(color:--color-y-300) bg-y-50 px-3 py-2 text-xs font-semibold text-y-900"
        >
            باقتك الحالية (المجانية) تدعم الدفع عند الاستلام فقط. بوابتا <span dir="ltr">Stripe</span> و<span dir="ltr">Paymob</span> متاحتان من الباقة الأساسية (Basic) فأعلى.
        </div>

        <form novalidate class="max-w-2xl overflow-hidden rounded-lg border border-k-200 bg-surface" @submit.prevent="submit">
            <Tabs v-model="tab" :tabs="tabs" :numbered="false">
                <template #cod>
                    <div class="space-y-2.5">
                        <label :class="toggleCls">
                            <span>
                                <span class="block text-xs font-extrabold text-k-900">تفعيل الدفع عند الاستلام</span>
                                <span class="block text-[14px] text-k-500">الطلب يُنشأ بحالة «جديد» ويُخصم المخزون فورًا.</span>
                            </span>
                            <input v-model="form.cod_enabled" type="checkbox" class="size-4 rounded border-k-300 text-c-600" />
                        </label>
                        <p v-if="form.errors.cod_enabled" :class="errCls">{{ form.errors.cod_enabled }}</p>
                    </div>
                </template>

                <template #stripe>
                    <fieldset :disabled="!gatewaysAllowed" class="space-y-2.5">
                        <label :class="toggleCls">
                            <span>
                                <span class="block text-xs font-extrabold text-k-900">تفعيل Stripe (بطاقات دولية)</span>
                                <span class="block text-[14px] text-k-500">العميل يُحوَّل لصفحة Stripe Checkout الآمنة.</span>
                            </span>
                            <input v-model="form.stripe_enabled" type="checkbox" class="size-4 rounded border-k-300 text-c-600" />
                        </label>
                        <p v-if="form.errors.stripe_enabled" :class="errCls">{{ form.errors.stripe_enabled }}</p>
                        <div>
                            <label :class="labelCls">المفتاح السري (Secret key)</label>
                            <input
                                v-model="form.stripe_secret_key"
                                type="password"
                                dir="ltr"
                                autocomplete="off"
                                :placeholder="secretPlaceholder('stripe_secret_key', 'sk_live_…')"
                                :class="[inputCls, 'font-mono']"
                            />
                            <p v-if="form.errors.stripe_secret_key" :class="errCls">{{ form.errors.stripe_secret_key }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">سر الـ Webhook (Signing secret)</label>
                            <input
                                v-model="form.stripe_webhook_secret"
                                type="password"
                                dir="ltr"
                                autocomplete="off"
                                :placeholder="secretPlaceholder('stripe_webhook_secret', 'whsec_…')"
                                :class="[inputCls, 'font-mono']"
                            />
                            <p v-if="form.errors.stripe_webhook_secret" :class="errCls">{{ form.errors.stripe_webhook_secret }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">رابط الـ Webhook (أضفه في لوحة Stripe لأحداث checkout.session.*)</label>
                            <div class="flex gap-1.5">
                                <input :value="webhookUrls.stripe" readonly dir="ltr" :class="[inputCls, 'font-mono']" />
                                <button type="button" class="shrink-0 rounded-md bg-kd-800 px-3 text-[14px] font-bold text-white" @click="copy(webhookUrls.stripe)">
                                    {{ copied === webhookUrls.stripe ? 'تم ✓' : 'نسخ' }}
                                </button>
                            </div>
                        </div>
                    </fieldset>
                </template>

                <template #paymob>
                    <fieldset :disabled="!gatewaysAllowed" class="space-y-2.5">
                        <label :class="toggleCls">
                            <span>
                                <span class="block text-xs font-extrabold text-k-900">تفعيل Paymob (بطاقات مصرية)</span>
                                <span class="block text-[14px] text-k-500">الدفع عبر iframe الخاص بـ Paymob Accept.</span>
                            </span>
                            <input v-model="form.paymob_enabled" type="checkbox" class="size-4 rounded border-k-300 text-c-600" />
                        </label>
                        <div>
                            <label :class="labelCls">API key</label>
                            <input
                                v-model="form.paymob_api_key"
                                type="password"
                                dir="ltr"
                                autocomplete="off"
                                :placeholder="secretPlaceholder('paymob_api_key', 'ZXlKaGJHY2lPaUpJVXpVeE1pSXNJ…')"
                                :class="[inputCls, 'font-mono']"
                            />
                            <p v-if="form.errors.paymob_api_key" :class="errCls">{{ form.errors.paymob_api_key }}</p>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label :class="labelCls">Integration ID</label>
                                <input v-model="form.paymob_integration_id" type="text" inputmode="numeric" dir="ltr" placeholder="4512345" :class="[inputCls, 'font-mono']" />
                                <p v-if="form.errors.paymob_integration_id" :class="errCls">{{ form.errors.paymob_integration_id }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">Iframe ID</label>
                                <input v-model="form.paymob_iframe_id" type="text" inputmode="numeric" dir="ltr" placeholder="851234" :class="[inputCls, 'font-mono']" />
                                <p v-if="form.errors.paymob_iframe_id" :class="errCls">{{ form.errors.paymob_iframe_id }}</p>
                            </div>
                        </div>
                        <div>
                            <label :class="labelCls">HMAC secret</label>
                            <input
                                v-model="form.paymob_hmac_secret"
                                type="password"
                                dir="ltr"
                                autocomplete="off"
                                :placeholder="secretPlaceholder('paymob_hmac_secret', 'HMAC…')"
                                :class="[inputCls, 'font-mono']"
                            />
                            <p v-if="form.errors.paymob_hmac_secret" :class="errCls">{{ form.errors.paymob_hmac_secret }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">رابط الـ Webhook (Transaction processed callback)</label>
                            <div class="flex gap-1.5">
                                <input :value="webhookUrls.paymob" readonly dir="ltr" :class="[inputCls, 'font-mono']" />
                                <button type="button" class="shrink-0 rounded-md bg-kd-800 px-3 text-[14px] font-bold text-white" @click="copy(webhookUrls.paymob)">
                                    {{ copied === webhookUrls.paymob ? 'تم ✓' : 'نسخ' }}
                                </button>
                            </div>
                            <p :class="hintCls">اضبط «Transaction response callback» على رابط صفحة الطلب أو اتركه، فالتأكيد يتم عبر هذا الرابط فقط.</p>
                        </div>
                    </fieldset>
                </template>

                <template #footer>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[14px] text-k-400">الحفظ يشمل كل التبويبات</span>
                        <button type="submit" :disabled="form.processing" class="rounded-md bg-c-500 px-5 py-1.5 text-xs font-bold text-white hover:bg-c-600 disabled:opacity-50">
                            {{ form.processing ? 'جاري الحفظ...' : 'حفظ إعدادات الدفع' }}
                        </button>
                    </div>
                </template>
            </Tabs>
        </form>
    </DashboardLayout>
</template>
