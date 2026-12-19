<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Tabs, { type TabItem } from '@/Components/Tabs.vue';
import { countErrors, firstTabWithErrors, revealFirstInvalid, type ErrorMatcher } from '@/composables/useTabbedForm';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import type { AppPageProps } from '@/types';

interface Zone {
    id: number;
    name: string;
    rate: string;
    free_shipping_over: string | null;
    estimated_days: number | null;
    is_active: boolean;
    sort_order: number;
}

defineProps<{ zones: Zone[] }>();

const page = usePage<AppPageProps>();
const currency = computed(() => page.props.tenant?.currency ?? '');
const editingId = ref<number | null>(null);

const form = useForm({
    name: '',
    estimated_days: '' as number | '',
    sort_order: 0,
    is_active: true,
    rate: '' as number | '',
    free_shipping_over: '' as number | '',
});

const tabDefs: { key: string; label: string; matchers: ErrorMatcher[] }[] = [
    { key: 'zone', label: 'المنطقة', matchers: ['name', 'estimated_days', 'sort_order', 'is_active'] },
    { key: 'cost', label: 'التكلفة', matchers: ['rate', 'free_shipping_over'] },
];
const tab = ref('zone');
const formEl = ref<HTMLFormElement | null>(null);
const tabs = computed<TabItem[]>(() => tabDefs.map((t) => ({ key: t.key, label: t.label, errors: countErrors(form.errors, t.matchers) })));
watch(
    () => form.errors,
    (errors) => {
        const key = firstTabWithErrors(errors, tabDefs);
        if (key) tab.value = key;
    },
);

function startEdit(zone: Zone) {
    editingId.value = zone.id;
    tab.value = 'zone';
    form.clearErrors();
    form.name = zone.name;
    form.estimated_days = zone.estimated_days ?? '';
    form.sort_order = zone.sort_order;
    form.is_active = zone.is_active;
    form.rate = Number(zone.rate);
    form.free_shipping_over = zone.free_shipping_over === null ? '' : Number(zone.free_shipping_over);
}

function resetForm() {
    editingId.value = null;
    tab.value = 'zone';
    form.reset();
    form.clearErrors();
}

async function submit() {
    if (await revealFirstInvalid(formEl.value, (key) => (tab.value = key))) return;

    const payload = () => ({
        ...form.data(),
        estimated_days: form.estimated_days === '' ? null : form.estimated_days,
        free_shipping_over: form.free_shipping_over === '' ? null : form.free_shipping_over,
    });
    const options = { preserveScroll: true, onSuccess: () => resetForm() };

    if (editingId.value) {
        form.transform(payload).put(`/dashboard/shipping/${editingId.value}`, options);
    } else {
        form.transform(payload).post('/dashboard/shipping', options);
    }
}

function toggle(zone: Zone) {
    router.put(`/dashboard/shipping/${zone.id}`, { ...zone, is_active: !zone.is_active }, { preserveScroll: true });
}

function remove(zone: Zone) {
    if (confirm(`حذف منطقة الشحن "${zone.name}"؟ الطلبات السابقة تحتفظ باسم المنطقة وتكلفتها.`)) {
        router.delete(`/dashboard/shipping/${zone.id}`, { preserveScroll: true });
    }
}

const inputCls = 'w-full rounded-md border border-k-300 bg-surface px-2.5 py-1.5 text-xs focus:border-c-500 focus:outline-none';
const labelCls = 'mb-1 block text-[13px] font-bold text-k-700';
const errCls = 'mt-0.5 text-[13px] text-m-600';
const hintCls = 'mt-0.5 text-[13px] text-k-400';
</script>

<template>
    <Head title="الشحن" />

    <DashboardLayout>
        <div>
            <h1 class="text-base font-extrabold text-k-900">مناطق الشحن</h1>
            <p class="mt-0.5 text-xs text-k-500">العميل يختار منطقته عند الدفع وتُحسب تكلفة الشحن تلقائيًا. بدون مناطق نشطة يكون الشحن مجانيًا.</p>
        </div>

        <div class="grid items-start gap-3 lg:grid-cols-12">
            <form ref="formEl" novalidate class="overflow-hidden rounded-lg border border-k-200 bg-surface lg:col-span-4" @submit.prevent="submit">
                <div class="px-4 pt-3 pb-2">
                    <h2 class="text-sm font-extrabold text-k-900">{{ editingId ? 'تعديل المنطقة' : 'منطقة جديدة' }}</h2>
                </div>

                <Tabs v-model="tab" :tabs="tabs">
                    <template #zone>
                        <div class="space-y-2.5">
                            <div>
                                <label :class="labelCls">اسم المنطقة</label>
                                <input v-model="form.name" type="text" required maxlength="120" placeholder="القاهرة الكبرى" :class="inputCls" />
                                <p v-if="form.errors.name" :class="errCls">{{ form.errors.name }}</p>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label :class="labelCls">مدة التوصيل (أيام)</label>
                                    <input v-model="form.estimated_days" type="number" min="0" max="60" placeholder="2" :class="inputCls" />
                                    <p v-if="form.errors.estimated_days" :class="errCls">{{ form.errors.estimated_days }}</p>
                                </div>
                                <div>
                                    <label :class="labelCls">ترتيب العرض</label>
                                    <input v-model.number="form.sort_order" type="number" min="0" :class="inputCls" />
                                </div>
                            </div>
                            <label class="flex items-center gap-2 text-xs font-semibold text-k-700">
                                <input v-model="form.is_active" type="checkbox" class="rounded border-k-300 text-c-600" />
                                <span>متاحة للعملاء</span>
                            </label>
                        </div>
                    </template>

                    <template #cost>
                        <div class="space-y-2.5">
                            <div>
                                <label :class="labelCls">تكلفة الشحن ({{ currency }})</label>
                                <input v-model="form.rate" type="number" required min="0" step="0.01" placeholder="50" :class="inputCls" />
                                <p v-if="form.errors.rate" :class="errCls">{{ form.errors.rate }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">شحن مجاني للطلبات من (اختياري)</label>
                                <input v-model="form.free_shipping_over" type="number" min="0" step="0.01" placeholder="1000" :class="inputCls" />
                                <p :class="hintCls">إذا بلغ الإجمالي الفرعي هذا المبلغ يصبح الشحن مجانيًا.</p>
                                <p v-if="form.errors.free_shipping_over" :class="errCls">{{ form.errors.free_shipping_over }}</p>
                            </div>
                        </div>
                    </template>

                    <template #footer="{ prev, next, isFirst, isLast }">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5">
                                <button v-if="!isFirst" type="button" class="rounded-md border border-k-300 bg-surface px-3 py-1.5 text-xs font-bold text-k-700 hover:bg-k-100" @click="prev">→</button>
                                <button v-if="!isLast" type="button" class="rounded-md bg-kd-800 px-3 py-1.5 text-xs font-bold text-white hover:bg-kd-900" @click="next">التالي ←</button>
                                <button v-if="editingId" type="button" class="rounded-md border border-k-300 bg-surface px-3 py-1.5 text-xs font-semibold text-k-600" @click="resetForm">إلغاء</button>
                            </div>
                            <button type="submit" :disabled="form.processing" class="rounded-md bg-c-500 px-4 py-1.5 text-xs font-bold text-white hover:bg-c-600 disabled:opacity-50">
                                {{ editingId ? 'حفظ' : 'إضافة المنطقة' }}
                            </button>
                        </div>
                    </template>
                </Tabs>
            </form>

            <div class="overflow-hidden rounded-lg border border-k-200 bg-surface lg:col-span-8">
                <div v-if="!zones.length" class="p-10 text-center text-sm text-k-400">لا توجد مناطق شحن بعد — الشحن مجاني حاليًا لكل الطلبات.</div>
                <table v-else class="w-full text-xs">
                    <thead class="border-b border-k-200 bg-k-50 text-k-500">
                        <tr>
                            <th class="px-3 py-1.5 text-start font-bold">المنطقة</th>
                            <th class="px-3 py-1.5 text-end font-bold">التكلفة</th>
                            <th class="px-3 py-1.5 text-end font-bold">مجاني من</th>
                            <th class="px-3 py-1.5 text-center font-bold">المدة</th>
                            <th class="px-3 py-1.5 text-center font-bold">الحالة</th>
                            <th class="px-3 py-1.5 text-end font-bold">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-k-100">
                        <tr v-for="z in zones" :key="z.id" :class="['hover:bg-k-50/70', editingId === z.id && 'bg-c-50/60']">
                            <td class="px-3 py-1.5 font-bold text-k-900">{{ z.name }}</td>
                            <td class="px-3 py-1.5 text-end tabular-nums">{{ Number(z.rate) === 0 ? 'مجاني' : z.rate }}</td>
                            <td class="px-3 py-1.5 text-end tabular-nums text-k-600">{{ z.free_shipping_over ?? '—' }}</td>
                            <td class="px-3 py-1.5 text-center text-k-600">{{ z.estimated_days !== null ? `${z.estimated_days} يوم` : '—' }}</td>
                            <td class="px-3 py-1.5 text-center">
                                <button
                                    type="button"
                                    :class="['rounded-full px-2 py-0.5 text-[13px] font-bold', z.is_active ? 'bg-c-50 text-c-700' : 'bg-k-100 text-k-500']"
                                    @click="toggle(z)"
                                >
                                    {{ z.is_active ? 'متاحة' : 'موقوفة' }}
                                </button>
                            </td>
                            <td class="px-3 py-1.5">
                                <div class="flex items-center justify-end gap-3">
                                    <button type="button" class="font-bold text-c-600 hover:underline" @click="startEdit(z)">تعديل</button>
                                    <button type="button" class="font-bold text-m-600 hover:underline" @click="remove(z)">حذف</button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </DashboardLayout>
</template>
