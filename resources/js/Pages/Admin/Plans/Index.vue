<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Tabs, { type TabItem } from '@/Components/Tabs.vue';
import { countErrors, firstTabWithErrors, revealFirstInvalid, type ErrorMatcher } from '@/composables/useTabbedForm';
import { money } from '@/composables/usePlatform';
import AdminLayout from '@/Layouts/AdminLayout.vue';

interface PlanRow {
    id: number;
    key: string;
    name: string;
    price_monthly: string | null;
    price_yearly: string | null;
    commission_rate: number;
    max_products: number | null;
    max_staff: number | null;
    is_active: boolean;
    is_public: boolean;
    sort_order: number;
    features: Record<string, boolean>;
    tenants_count: number;
}

const props = defineProps<{
    plans: PlanRow[];
    featureLabels: Record<string, string>;
    enforcedFeatures: string[];
    currency: string;
}>();

const editingId = ref<number | null>(null);
const editing = computed(() => props.plans.find((p) => p.id === editingId.value) ?? null);

const emptyFeatures = () => Object.fromEntries(Object.keys(props.featureLabels).map((k) => [k, false])) as Record<string, boolean>;

const form = useForm({
    key: '',
    name: '',
    is_active: true,
    is_public: true,
    sort_order: 0,
    price_monthly: '' as number | '',
    price_yearly: '' as number | '',
    commission_percent: 0 as number | '',
    max_products: '' as number | '',
    max_staff: '' as number | '',
    features: emptyFeatures(),
});

const tabDefs: { key: string; label: string; matchers: ErrorMatcher[] }[] = [
    { key: 'basic', label: 'الأساسيات', matchers: ['key', 'name', 'is_active', 'is_public', 'sort_order'] },
    { key: 'pricing', label: 'التسعير', matchers: ['price_monthly', 'price_yearly', 'commission_percent'] },
    { key: 'limits', label: 'الحدود', matchers: ['max_products', 'max_staff'] },
    { key: 'features', label: 'الميزات', matchers: [/^features/] },
];
const tab = ref('basic');
const formEl = ref<HTMLFormElement | null>(null);
const tabs = computed<TabItem[]>(() => tabDefs.map((t) => ({ key: t.key, label: t.label, errors: countErrors(form.errors, t.matchers) })));
watch(
    () => form.errors,
    (errors) => {
        const key = firstTabWithErrors(errors, tabDefs);
        if (key) tab.value = key;
    },
);

function startEdit(p: PlanRow) {
    editingId.value = p.id;
    tab.value = 'basic';
    form.clearErrors();
    form.key = p.key;
    form.name = p.name;
    form.is_active = p.is_active;
    form.is_public = p.is_public;
    form.sort_order = p.sort_order;
    form.price_monthly = p.price_monthly === null ? '' : Number(p.price_monthly);
    form.price_yearly = p.price_yearly === null ? '' : Number(p.price_yearly);
    form.commission_percent = Math.round(p.commission_rate * 10000) / 100;
    form.max_products = p.max_products ?? '';
    form.max_staff = p.max_staff ?? '';
    form.features = { ...emptyFeatures(), ...p.features };
}

function resetForm() {
    editingId.value = null;
    tab.value = 'basic';
    form.reset();
    form.features = emptyFeatures();
    form.clearErrors();
}

const nullable = (v: number | '') => (v === '' ? null : v);

async function submit() {
    if (await revealFirstInvalid(formEl.value, (key) => (tab.value = key))) return;

    const payload = () => {
        const { key, ...rest } = form.data();
        return {
            ...(editingId.value ? {} : { key }),
            ...rest,
            price_monthly: nullable(form.price_monthly),
            price_yearly: nullable(form.price_yearly),
            max_products: nullable(form.max_products),
            max_staff: nullable(form.max_staff),
        };
    };
    const options = { preserveScroll: true, onSuccess: () => resetForm() };

    if (editingId.value) {
        form.transform(payload).put(`/admin/plans/${editingId.value}`, options);
    } else {
        form.transform(payload).post('/admin/plans', options);
    }
}

function suggestYearly() {
    if (form.price_monthly !== '') form.price_yearly = Number(form.price_monthly) * 10;
}

function remove(p: PlanRow) {
    if (confirm(`حذف الباقة "${p.name}"؟`)) router.delete(`/admin/plans/${p.id}`, { preserveScroll: true });
}

const inputCls = 'w-full rounded-md border border-k-300 bg-surface px-2.5 py-1.5 text-xs focus:border-c-500 focus:outline-none disabled:bg-k-100 disabled:text-k-400';
const labelCls = 'mb-1 block text-[14px] font-bold text-k-700';
const errCls = 'mt-0.5 text-[14px] text-m-600';
const hintCls = 'mt-0.5 text-[14px] text-k-400';
</script>

<template>
    <Head title="الباقات" />

    <AdminLayout>
        <div>
            <h1 class="text-base font-extrabold text-k-900">الباقات وحدودها</h1>
            <p class="mt-0.5 text-xs text-k-500">أي تعديل يُطبق فورًا على كل المتاجر المشتركة في الباقة (حد المنتجات، بوابات الدفع…). الأسعار بالـ {{ currency }}.</p>
        </div>

        <div class="grid items-start gap-3 lg:grid-cols-12">
            <form ref="formEl" novalidate class="overflow-hidden rounded-lg border border-k-200 bg-surface lg:col-span-4" @submit.prevent="submit">
                <div class="px-4 pt-3 pb-2">
                    <h2 class="text-sm font-extrabold text-k-900">{{ editing ? `تعديل: ${editing.name}` : 'باقة جديدة' }}</h2>
                    <p v-if="editing?.tenants_count" class="text-[14px] text-y-800">عليها {{ editing.tenants_count }} متجر — التعديل يؤثر عليهم فورًا.</p>
                </div>

                <Tabs v-model="tab" :tabs="tabs">
                    <template #basic>
                        <div class="space-y-2.5">
                            <div>
                                <label :class="labelCls">المعرّف (لا يتغير بعد الإنشاء)</label>
                                <input v-model="form.key" type="text" required dir="ltr" pattern="[a-z][a-z0-9_]*" maxlength="30" placeholder="growth" :disabled="!!editing" :class="[inputCls, 'font-mono']" />
                                <p v-if="form.errors.key" :class="errCls">{{ form.errors.key }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">اسم الباقة</label>
                                <input v-model="form.name" type="text" required maxlength="120" placeholder="باقة النمو (Growth)" :class="inputCls" />
                                <p v-if="form.errors.name" :class="errCls">{{ form.errors.name }}</p>
                            </div>
                            <div class="flex flex-wrap gap-x-4 gap-y-1.5">
                                <label class="flex items-center gap-2 text-xs font-semibold text-k-700">
                                    <input v-model="form.is_active" type="checkbox" class="rounded border-k-300" />
                                    <span>متاحة للاشتراك</span>
                                </label>
                                <label class="flex items-center gap-2 text-xs font-semibold text-k-700">
                                    <input v-model="form.is_public" type="checkbox" class="rounded border-k-300" />
                                    <span>تظهر في صفحة الأسعار</span>
                                </label>
                            </div>
                            <p v-if="form.errors.is_active" :class="errCls">{{ form.errors.is_active }}</p>
                            <div>
                                <label :class="labelCls">ترتيب العرض</label>
                                <input v-model.number="form.sort_order" type="number" min="0" max="999" :class="[inputCls, 'w-24']" />
                            </div>
                        </div>
                    </template>

                    <template #pricing>
                        <div class="space-y-2.5">
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label :class="labelCls">السعر الشهري</label>
                                    <input v-model="form.price_monthly" type="number" min="0" step="0.01" placeholder="299" :class="inputCls" />
                                    <p v-if="form.errors.price_monthly" :class="errCls">{{ form.errors.price_monthly }}</p>
                                </div>
                                <div>
                                    <label :class="labelCls">السعر السنوي</label>
                                    <input v-model="form.price_yearly" type="number" min="0" step="0.01" placeholder="2990" :class="inputCls" />
                                    <button type="button" class="mt-0.5 text-[14px] font-bold text-c-600 hover:underline" @click="suggestYearly">= 10 أشهر (شهران مجانًا)</button>
                                </div>
                            </div>
                            <p :class="hintCls">اترك السعر فارغًا لـ «حسب الاتفاق»؛ فواتيرها تُنشأ بحالة «تحتاج مراجعة».</p>
                            <div>
                                <label :class="labelCls">عمولة المبيعات (%)</label>
                                <input v-model="form.commission_percent" type="number" required min="0" max="50" step="0.01" :class="[inputCls, 'w-28']" />
                                <p :class="hintCls">تُحسب شهريًا من الطلبات المُسلّمة (بدون الشحن) وتُضاف للفاتورة الشهرية.</p>
                                <p v-if="form.errors.commission_percent" :class="errCls">{{ form.errors.commission_percent }}</p>
                            </div>
                        </div>
                    </template>

                    <template #limits>
                        <div class="space-y-2.5">
                            <div>
                                <label :class="labelCls">الحد الأقصى للمنتجات</label>
                                <input v-model="form.max_products" type="number" min="1" placeholder="غير محدود" :class="inputCls" />
                                <p v-if="form.errors.max_products" :class="errCls">{{ form.errors.max_products }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">الحد الأقصى للموظفين</label>
                                <input v-model="form.max_staff" type="number" min="1" placeholder="غير محدود" :class="inputCls" />
                                <p v-if="form.errors.max_staff" :class="errCls">{{ form.errors.max_staff }}</p>
                            </div>
                            <p :class="hintCls">اترك الحقل فارغًا = غير محدود.</p>
                        </div>
                    </template>

                    <template #features>
                        <div class="space-y-1.5">
                            <label v-for="(label, key) in featureLabels" :key="key" class="flex items-center gap-2 rounded-md border border-k-200 px-2.5 py-1.5 text-xs">
                                <input v-model="form.features[key]" type="checkbox" class="rounded border-k-300" />
                                <span class="font-semibold text-k-800">{{ label }}</span>
                                <span v-if="!enforcedFeatures.includes(String(key))" class="ms-auto rounded bg-k-100 px-1.5 text-[13px] text-k-500">تُفعَّل مع ميزتها لاحقًا</span>
                            </label>
                        </div>
                    </template>

                    <template #footer="{ prev, next, isFirst, isLast }">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5">
                                <button v-if="!isFirst" type="button" class="rounded-md border border-k-300 bg-surface px-3 py-1.5 text-xs font-bold text-k-700 hover:bg-k-100" @click="prev">→</button>
                                <button v-if="!isLast" type="button" class="rounded-md bg-kd-800 px-3 py-1.5 text-xs font-bold text-white hover:bg-kd-900" @click="next">التالي ←</button>
                                <button v-if="editing" type="button" class="rounded-md border border-k-300 bg-surface px-3 py-1.5 text-xs font-semibold text-k-600" @click="resetForm">إلغاء</button>
                            </div>
                            <button type="submit" :disabled="form.processing" class="rounded-md bg-c-500 px-4 py-1.5 text-xs font-bold text-white hover:bg-c-600 disabled:opacity-50">
                                {{ editing ? 'حفظ' : 'إضافة الباقة' }}
                            </button>
                        </div>
                    </template>
                </Tabs>
            </form>

            <div class="overflow-hidden rounded-lg border border-k-200 bg-surface lg:col-span-8">
                <table class="w-full text-xs">
                    <thead class="border-b border-k-200 bg-k-50 text-k-500">
                        <tr>
                            <th class="px-3 py-1.5 text-start font-bold">الباقة</th>
                            <th class="px-3 py-1.5 text-end font-bold">شهري</th>
                            <th class="px-3 py-1.5 text-end font-bold">سنوي</th>
                            <th class="px-3 py-1.5 text-center font-bold">العمولة</th>
                            <th class="px-3 py-1.5 text-center font-bold">المنتجات</th>
                            <th class="px-3 py-1.5 text-center font-bold">الموظفون</th>
                            <th class="px-3 py-1.5 text-center font-bold">المتاجر</th>
                            <th class="px-3 py-1.5 text-end font-bold">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-k-100">
                        <tr v-for="p in plans" :key="p.id" :class="['hover:bg-k-50/70', editingId === p.id && 'bg-c-50/60']">
                            <td class="px-3 py-1.5">
                                <div class="font-bold text-k-900">{{ p.name }}</div>
                                <div class="flex items-center gap-1">
                                    <span class="font-mono text-[13px] text-k-400" dir="ltr">{{ p.key }}</span>
                                    <span v-if="!p.is_active" class="rounded bg-m-50 px-1 text-[12px] font-bold text-m-700">موقوفة</span>
                                    <span v-else-if="!p.is_public" class="rounded bg-k-100 px-1 text-[12px] font-bold text-k-500">مخفية</span>
                                    <span v-if="p.features.payment_gateways" class="rounded bg-c-50 px-1 text-[12px] font-bold text-c-700">بوابات دفع</span>
                                </div>
                            </td>
                            <td class="px-3 py-1.5 text-end tabular-nums">{{ p.price_monthly === null ? 'حسب الاتفاق' : money(p.price_monthly) }}</td>
                            <td class="px-3 py-1.5 text-end tabular-nums text-k-600">{{ p.price_yearly === null ? '—' : money(p.price_yearly) }}</td>
                            <td class="px-3 py-1.5 text-center tabular-nums">{{ (p.commission_rate * 100).toFixed(2).replace(/\.?0+$/, '') }}%</td>
                            <td class="px-3 py-1.5 text-center tabular-nums">{{ p.max_products ?? '∞' }}</td>
                            <td class="px-3 py-1.5 text-center tabular-nums">{{ p.max_staff ?? '∞' }}</td>
                            <td class="px-3 py-1.5 text-center font-bold tabular-nums">{{ p.tenants_count }}</td>
                            <td class="px-3 py-1.5">
                                <div class="flex items-center justify-end gap-3">
                                    <button type="button" class="font-bold text-c-600 hover:underline" @click="startEdit(p)">تعديل</button>
                                    <button v-if="!p.tenants_count && p.key !== 'free'" type="button" class="font-bold text-m-600 hover:underline" @click="remove(p)">حذف</button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AdminLayout>
</template>
