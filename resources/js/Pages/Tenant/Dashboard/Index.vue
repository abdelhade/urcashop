<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AreaChart, { type AreaPoint } from '@/Components/charts/AreaChart.vue';
import DonutChart from '@/Components/charts/DonutChart.vue';
import HBarChart, { type BarItem } from '@/Components/charts/HBarChart.vue';
import Tabs, { type TabItem } from '@/Components/Tabs.vue';
import { countErrors, firstTabWithErrors, revealFirstInvalid, type ErrorMatcher } from '@/composables/useTabbedForm';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import { CMYK } from '@/theme';

interface LowStockItem {
    id: number;
    title: string;
    sku: string;
    stock: number;
    low_stock_threshold: number;
    product?: { id: number; name: string; slug: string };
}

interface MovementItem {
    id: number;
    quantity_change: number;
    stock_after: number;
    reason: string;
    note: string | null;
    created_at: string;
    variant?: { sku: string; product?: { name: string } };
    user?: { name: string } | null;
}

const props = defineProps<{
    stats: {
        products_total: number;
        products_active: number;
        products_limit: number | null;
        categories_total: number;
        low_stock_count: number;
        out_of_stock_count: number;
        units_total: number;
        stock_value: number;
    };
    charts: {
        movements: AreaPoint[];
        stock_health: { healthy: number; low: number; out: number };
        category_units: BarItem[];
    };
    lowStockVariants: LowStockItem[];
    recentMovements: MovementItem[];
    settings: {
        store_name: string;
        tagline: string | null;
        primary_color: string;
        contact_email: string | null;
        contact_phone: string | null;
        currency: string;
        locale: string;
        timezone: string;
        onboarding_completed: boolean;
    };
    currencies: Record<string, string>;
    planInfo: {
        name: string;
        billing_mode?: string;
        price_monthly?: number | null;
        price_yearly?: number | null;
        order_fee?: number;
        discount_rate?: number;
        effective_order_fee?: number;
        setup_fee?: number;
        max_completed_orders?: number | null;
        max_products: number | null;
        max_staff: number | null;
    };
    billing?: {
        billing_mode: string;
        effective_order_fee: number;
        wallet_balance: number;
        unbilled_amount: number;
        completed_orders_count: number;
        max_completed_orders: number | null;
        current_period_ends_at: string | null;
        free_limit_reached: boolean;
        customer_data_locked: boolean;
    } | null;
}>();

const planBillingLine = computed(() => {
    const b = props.billing;
    if (!b) return props.planInfo.name;
    const money = (n: number) => `${n.toLocaleString('en-US')} ج`;
    switch (b.billing_mode) {
        case 'free':
            return `طلبات تامة ${b.completed_orders_count} من ${b.max_completed_orders ?? '—'}${b.free_limit_reached ? ' · وصلت لحد الباقة' : ''}`;
        case 'prepaid':
            return `${money(b.effective_order_fee)} للطلب التام · رصيدك ${money(b.wallet_balance)}`;
        case 'invoice':
            return `${money(b.effective_order_fee)} للطلب التام · مستحق متراكم ${money(b.unbilled_amount)}`;
        case 'annual':
            return b.current_period_ends_at ? `اشتراك سنوي حتى ${new Date(b.current_period_ends_at).toLocaleDateString('ar-EG')} · طلبات غير محدودة` : 'اشتراك سنوي · جدّد لاستكمال العمل';
        default:
            return props.planInfo.name;
    }
});

const showSettings = ref(!props.settings.onboarding_completed);

const settingsForm = useForm({
    store_name: props.settings.store_name,
    tagline: props.settings.tagline ?? '',
    primary_color: props.settings.primary_color || CMYK.cyan,
    contact_email: props.settings.contact_email ?? '',
    contact_phone: props.settings.contact_phone ?? '',
    currency: props.settings.currency || 'EGP',
    locale: props.settings.locale || 'ar',
    timezone: props.settings.timezone || 'Africa/Cairo',
    onboarding_completed: true,
});

const settingsTabDefs: { key: string; label: string; matchers: ErrorMatcher[] }[] = [
    { key: 'identity', label: 'الهوية', matchers: ['store_name', 'tagline'] },
    { key: 'look', label: 'المظهر', matchers: ['primary_color'] },
    { key: 'currency', label: 'العملة', matchers: ['currency', 'locale', 'timezone'] },
    { key: 'contact', label: 'التواصل', matchers: ['contact_email', 'contact_phone'] },
];
const settingsTab = ref('identity');
const settingsEl = ref<HTMLFormElement | null>(null);
const settingsTabs = computed<TabItem[]>(() =>
    settingsTabDefs.map((t) => ({ key: t.key, label: t.label, errors: countErrors(settingsForm.errors, t.matchers) })),
);
watch(
    () => settingsForm.errors,
    (errors) => {
        const key = firstTabWithErrors(errors, settingsTabDefs);
        if (key) settingsTab.value = key;
    },
);

const inputCls = 'w-full rounded-md border border-k-300 bg-surface px-2.5 py-1.5 text-xs focus:border-c-500 focus:outline-none';
const labelCls = 'mb-1 block text-[14px] font-bold text-k-700';

async function saveSettings() {
    if (await revealFirstInvalid(settingsEl.value, (key) => (settingsTab.value = key))) {
        return;
    }

    settingsForm.put('/dashboard/settings', {
        preserveScroll: true,
        onSuccess: () => {
            showSettings.value = false;
        },
    });
}

const fmt = (n: number) => n.toLocaleString('en-US');

const kpis = computed(() => [
    {
        label: 'المنتجات',
        value: fmt(props.stats.products_total),
        sub: props.stats.products_limit !== null ? `من ${props.stats.products_limit} في الباقة` : 'غير محدود',
        bar: 'bg-c-500',
        text: 'text-c-700',
    },
    {
        label: 'منتجات منشورة',
        value: fmt(props.stats.products_active),
        sub: `${props.stats.categories_total} تصنيف`,
        bar: 'bg-c-300',
        text: 'text-k-800',
    },
    {
        label: 'وحدات المخزون',
        value: fmt(props.stats.units_total),
        sub: 'إجمالي القطع',
        bar: 'bg-k-800',
        text: 'text-k-800',
    },
    {
        label: 'قيمة المخزون',
        value: fmt(Math.round(props.stats.stock_value)),
        sub: props.settings.currency,
        bar: 'bg-m-500',
        text: 'text-m-700',
    },
    {
        label: 'مخزون منخفض',
        value: fmt(props.stats.low_stock_count),
        sub: 'تحت حد التنبيه',
        bar: 'bg-y-500',
        text: 'text-y-700',
    },
    {
        label: 'نفد المخزون',
        value: fmt(props.stats.out_of_stock_count),
        sub: 'يحتاج إعادة توريد',
        bar: 'bg-m-500',
        text: props.stats.out_of_stock_count > 0 ? 'text-m-700' : 'text-k-800',
    },
]);

const healthItems = computed(() => [
    { label: 'سليم', value: props.charts.stock_health.healthy, color: CMYK.cyan },
    { label: 'منخفض', value: props.charts.stock_health.low, color: CMYK.yellow },
    { label: 'نفد', value: props.charts.stock_health.out, color: CMYK.magenta },
]);

const totals = computed(() =>
    props.charts.movements.reduce(
        (acc, d) => ({ in: acc.in + d.a, out: acc.out + d.b }),
        { in: 0, out: 0 },
    ),
);

const planUsagePct = computed(() => {
    if (props.stats.products_limit === null || props.stats.products_limit === 0) {
        return 0;
    }
    return Math.min(100, Math.round((props.stats.products_total / props.stats.products_limit) * 100));
});

const reasonLabels: Record<string, string> = {
    initial: 'رصيد افتتاحي',
    restock: 'توريد',
    sale: 'بيع',
    manual_adjustment: 'تعديل يدوي',
    reservation: 'حجز طلب',
    reservation_released: 'تحرير حجز',
};

const reasonLabel = (reason: string) => reasonLabels[reason] ?? reason;

const timeFmt = new Intl.DateTimeFormat('ar-EG', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const when = (iso: string) => timeFmt.format(new Date(iso));
</script>

<template>
    <Head title="لوحة التحكم" />

    <DashboardLayout>
        <div class="flex flex-1 flex-col gap-3">
            <!-- Page header -->
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <div class="min-w-0">
                    <h1 class="text-base font-extrabold leading-tight">لوحة التحكم</h1>
                    <p class="text-[14px] text-k-500">
                        {{ planInfo.name }} · {{ planBillingLine }}
                    </p>
                    <Link v-if="billing?.customer_data_locked" href="/dashboard/billing" class="text-[14px] font-bold text-y-800 hover:underline">
                        توجد مستحقات على الباقة — بيانات العملاء مخفية →
                    </Link>
                </div>

                <div v-if="stats.products_limit !== null" class="flex items-center gap-2 text-[14px] text-k-500">
                    <span>استهلاك الباقة</span>
                    <div class="h-1.5 w-28 overflow-hidden rounded-full bg-k-200">
                        <div
                            class="h-full rounded-full transition-all"
                            :class="planUsagePct >= 90 ? 'bg-m-500' : 'bg-c-500'"
                            :style="{ width: `${planUsagePct}%` }"
                        ></div>
                    </div>
                    <b class="text-k-700">{{ stats.products_total }}/{{ stats.products_limit }}</b>
                </div>

                <div class="ms-auto flex items-center gap-2">
                    <button
                        type="button"
                        @click="showSettings = true"
                        class="rounded-md border border-k-300 bg-surface px-3 py-1 text-[14px] font-bold text-k-700 hover:bg-k-50"
                    >
                        إعدادات المتجر
                    </button>
                    <Link
                        href="/dashboard/products/create"
                        class="rounded-md bg-c-500 px-3 py-1 text-[14px] font-bold text-white shadow-sm hover:bg-c-600"
                    >
                        + منتج جديد
                    </Link>
                </div>
            </div>

            <!-- KPI strip -->
            <section class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
                <div
                    v-for="kpi in kpis"
                    :key="kpi.label"
                    class="relative overflow-hidden rounded-lg border border-k-200 bg-surface px-3 py-2"
                >
                    <span class="absolute inset-x-0 top-0 h-0.5" :class="kpi.bar"></span>
                    <div class="text-[14px] font-semibold text-k-500">{{ kpi.label }}</div>
                    <div class="mt-0.5 text-xl font-extrabold leading-none" :class="kpi.text">{{ kpi.value }}</div>
                    <div class="mt-1 truncate text-[13px] text-k-400">{{ kpi.sub }}</div>
                </div>
            </section>

            <!-- Charts row -->
            <section class="grid min-h-[15rem] flex-1 grid-cols-1 gap-2 lg:grid-cols-12">
                <div class="flex min-h-[15rem] flex-col rounded-lg border border-k-200 bg-surface p-3 lg:col-span-6">
                    <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-xs font-extrabold">حركة المخزون — آخر 14 يومًا</h2>
                        <div class="flex items-center gap-3 text-[13px] text-k-500">
                            <span class="flex items-center gap-1">
                                <i class="inline-block size-2 rounded-full bg-c-500"></i>وارد <b class="text-k-800">{{ totals.in }}</b>
                            </span>
                            <span class="flex items-center gap-1">
                                <i class="inline-block size-2 rounded-full bg-m-500"></i>صادر <b class="text-k-800">{{ totals.out }}</b>
                            </span>
                        </div>
                    </div>
                    <div class="min-h-0 flex-1">
                        <AreaChart :data="charts.movements" a-label="وارد (توريد)" b-label="صادر (بيع/تعديل)" />
                    </div>
                </div>

                <div class="flex min-h-[15rem] flex-col rounded-lg border border-k-200 bg-surface p-3 lg:col-span-3">
                    <h2 class="mb-1 text-xs font-extrabold">صحة المخزون</h2>
                    <div class="min-h-0 flex-1">
                        <DonutChart :items="healthItems" center-label="متغير" />
                    </div>
                </div>

                <div class="flex min-h-[15rem] flex-col rounded-lg border border-k-200 bg-surface p-3 lg:col-span-3">
                    <h2 class="mb-1 text-xs font-extrabold">الوحدات حسب التصنيف</h2>
                    <div class="min-h-0 flex-1">
                        <HBarChart :items="charts.category_units" />
                    </div>
                </div>
            </section>

            <!-- Lists row -->
            <section class="grid min-h-[13rem] flex-1 grid-cols-1 gap-2 lg:grid-cols-12">
                <div class="flex min-h-[13rem] flex-col rounded-lg border border-k-200 bg-surface p-3 lg:col-span-6">
                    <div class="mb-1 flex items-center justify-between">
                        <h2 class="text-xs font-extrabold">منتجات قاربت على النفاد</h2>
                        <Link href="/dashboard/products" class="text-[14px] font-bold text-c-600 hover:underline">إدارة المخزون ←</Link>
                    </div>

                    <div v-if="lowStockVariants.length === 0" class="flex flex-1 items-center justify-center text-[14px] text-k-400">
                        جميع المنتجات ضمن حدود المخزون الآمنة
                    </div>
                    <div v-else class="min-h-0 flex-1 overflow-y-auto">
                        <table class="w-full text-[14px]">
                            <tbody class="divide-y divide-k-100">
                                <tr v-for="item in lowStockVariants" :key="item.id">
                                    <td class="py-1.5 pe-2">
                                        <div class="font-bold text-k-800">{{ item.product?.name }}</div>
                                        <div class="text-k-400">{{ item.title }} · <span class="font-mono">{{ item.sku }}</span></div>
                                    </td>
                                    <td class="py-1.5 text-end">
                                        <span
                                            class="rounded-full px-2 py-0.5 font-bold"
                                            :class="item.stock === 0 ? 'bg-m-100 text-m-700' : 'bg-y-100 text-y-800'"
                                        >
                                            {{ item.stock === 0 ? 'نفد' : `متبقي ${item.stock}` }}
                                            <span class="font-normal opacity-70">/ {{ item.low_stock_threshold }}</span>
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="flex min-h-[13rem] flex-col rounded-lg border border-k-200 bg-surface p-3 lg:col-span-6">
                    <h2 class="mb-1 text-xs font-extrabold">آخر حركات المخزون</h2>

                    <div v-if="recentMovements.length === 0" class="flex flex-1 items-center justify-center text-[14px] text-k-400">
                        لا توجد حركات مسجلة بعد
                    </div>
                    <div v-else class="min-h-0 flex-1 overflow-y-auto">
                        <table class="w-full text-[14px]">
                            <tbody class="divide-y divide-k-100">
                                <tr v-for="mv in recentMovements" :key="mv.id">
                                    <td class="py-1.5 pe-2">
                                        <div class="font-bold text-k-800">
                                            {{ mv.variant?.product?.name }}
                                            <span class="font-mono font-normal text-k-400">{{ mv.variant?.sku }}</span>
                                        </div>
                                        <div class="text-k-400">{{ reasonLabel(mv.reason) }} · {{ when(mv.created_at) }}</div>
                                    </td>
                                    <td class="py-1.5 text-end">
                                        <div class="font-extrabold" :class="mv.quantity_change >= 0 ? 'text-c-600' : 'text-m-600'">
                                            {{ mv.quantity_change >= 0 ? `+${mv.quantity_change}` : mv.quantity_change }}
                                        </div>
                                        <div class="text-[13px] text-k-400">الرصيد {{ mv.stock_after }}</div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>

        <!-- Settings modal (tabs: كل تاب مهمة واحدة) -->
        <div
            v-if="showSettings"
            class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-kd-950/50 p-4"
            @click.self="settings.onboarding_completed && (showSettings = false)"
        >
            <form
                ref="settingsEl"
                novalidate
                class="mt-8 w-full max-w-xl overflow-hidden rounded-xl border border-k-200 bg-surface shadow-2xl"
                @submit.prevent="saveSettings"
            >
                <div class="flex items-start justify-between px-4 pt-3 pb-2">
                    <div>
                        <h2 class="text-sm font-extrabold">
                            {{ settings.onboarding_completed ? 'إعدادات المتجر' : 'معالج الإعداد السريع' }}
                        </h2>
                        <p class="text-[14px] text-k-500">كل تاب يحتوي على خطوة واحدة صغيرة</p>
                    </div>
                    <button
                        v-if="settings.onboarding_completed"
                        type="button"
                        class="rounded-md px-2 py-0.5 text-lg leading-none text-k-400 hover:bg-k-100"
                        @click="showSettings = false"
                    >
                        ×
                    </button>
                </div>

                <Tabs v-model="settingsTab" :tabs="settingsTabs">
                    <template #identity>
                        <div class="grid gap-3">
                            <div>
                                <label :class="labelCls">اسم المتجر</label>
                                <input v-model="settingsForm.store_name" type="text" required :class="inputCls" />
                                <p v-if="settingsForm.errors.store_name" class="mt-0.5 text-[14px] text-m-600">{{ settingsForm.errors.store_name }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">شعار نصي (Tagline)</label>
                                <input v-model="settingsForm.tagline" type="text" :class="inputCls" />
                                <p v-if="settingsForm.errors.tagline" class="mt-0.5 text-[14px] text-m-600">{{ settingsForm.errors.tagline }}</p>
                            </div>
                        </div>
                    </template>

                    <template #look>
                        <div>
                            <label :class="labelCls">اللون الرئيسي للمتجر</label>
                            <div class="flex items-center gap-2">
                                <input v-model="settingsForm.primary_color" type="color" class="h-8 w-10 cursor-pointer rounded border border-k-300 p-0.5" />
                                <input v-model="settingsForm.primary_color" type="text" dir="ltr" :class="[inputCls, 'flex-1 font-mono']" />
                            </div>
                            <div class="mt-2 flex gap-1.5">
                                <button
                                    v-for="c in [CMYK.cyan, CMYK.magenta, CMYK.yellow, CMYK.black]"
                                    :key="c"
                                    type="button"
                                    class="size-6 rounded-full border border-k-200"
                                    :style="{ background: c }"
                                    @click="settingsForm.primary_color = c"
                                ></button>
                            </div>
                            <p v-if="settingsForm.errors.primary_color" class="mt-0.5 text-[14px] text-m-600">{{ settingsForm.errors.primary_color }}</p>
                        </div>
                    </template>

                    <template #currency>
                        <div>
                            <label :class="labelCls">عملة المتجر (عملة واحدة)</label>
                            <select v-model="settingsForm.currency" :class="inputCls">
                                <option v-for="(label, code) in currencies" :key="code" :value="code">{{ label }}</option>
                            </select>
                            <p v-if="settingsForm.errors.currency" class="mt-0.5 text-[14px] text-m-600">{{ settingsForm.errors.currency }}</p>
                        </div>
                    </template>

                    <template #contact>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label :class="labelCls">بريد التواصل</label>
                                <input v-model="settingsForm.contact_email" type="email" dir="ltr" :class="inputCls" />
                                <p v-if="settingsForm.errors.contact_email" class="mt-0.5 text-[14px] text-m-600">{{ settingsForm.errors.contact_email }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">هاتف المتجر</label>
                                <input v-model="settingsForm.contact_phone" type="text" dir="ltr" placeholder="+201000000000" :class="inputCls" />
                                <p v-if="settingsForm.errors.contact_phone" class="mt-0.5 text-[14px] text-m-600">{{ settingsForm.errors.contact_phone }}</p>
                            </div>
                        </div>
                    </template>

                    <template #footer="{ prev, next, isFirst, isLast }">
                        <div class="flex items-center justify-between gap-2">
                            <button
                                v-if="settings.onboarding_completed"
                                type="button"
                                class="rounded-md border border-k-300 bg-surface px-4 py-1.5 text-xs font-bold text-k-600"
                                @click="showSettings = false"
                            >
                                إلغاء
                            </button>
                            <span v-else></span>
                            <div class="flex items-center gap-2">
                                <button v-if="!isFirst" type="button" class="rounded-md border border-k-300 bg-surface px-4 py-1.5 text-xs font-bold text-k-700 hover:bg-k-100" @click="prev">→ السابق</button>
                                <button v-if="!isLast" type="button" class="rounded-md bg-kd-800 px-4 py-1.5 text-xs font-bold text-white hover:bg-kd-900" @click="next">التالي ←</button>
                                <button
                                    v-if="isLast || settings.onboarding_completed"
                                    type="submit"
                                    :disabled="settingsForm.processing"
                                    class="rounded-md bg-c-500 px-5 py-1.5 text-xs font-bold text-white hover:bg-c-600 disabled:opacity-50"
                                >
                                    {{ settingsForm.processing ? 'جاري الحفظ...' : 'حفظ' }}
                                </button>
                            </div>
                        </div>
                    </template>
                </Tabs>
            </form>
        </div>
    </DashboardLayout>
</template>
