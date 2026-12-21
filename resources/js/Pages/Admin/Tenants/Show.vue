<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Tabs, { type TabItem } from '@/Components/Tabs.vue';
import { countErrors } from '@/composables/useTabbedForm';
import { dateOnly, dateTime, daysUntil, invoiceStatusClass, money, tenantStatusClass } from '@/composables/usePlatform';
import AdminLayout from '@/Layouts/AdminLayout.vue';

interface Invoice {
    id: number;
    number: string;
    period: string;
    total: string;
    status: string;
    status_label: string;
    due_at: string | null;
}

const props = defineProps<{
    tenant: {
        id: string;
        name: string;
        domain: string | null;
        plan: string;
        billing_cycle: string;
        status: string;
        suspended_reason: string | null;
        is_demo: boolean;
        created_at: string;
        cancelled_at: string | null;
        purge_at: string | null;
        current_period_ends_at: string | null;
    };
    metrics: {
        owner: { id: number; name: string; email: string } | null;
        currency: string;
        products: number;
        staff: number;
        customers: number;
        orders: number;
        orders_month: number;
        sales_total: number;
        last_order_at: string | null;
    } | null;
    invoices: Invoice[];
    audit: { id: number; action_label: string; description: string; user: string; at: string }[];
    plans: { key: string; name: string; is_active: boolean; price_monthly: string | null; price_yearly: string | null; max_products: number | null }[];
    statusLabels: Record<string, string>;
    suspendReasons: Record<string, string>;
    billingCycles: Record<string, string>;
    retentionDays: number;
}>();

const isCancelled = computed(() => props.tenant.status === 'cancelled');
const purgeIn = computed(() => daysUntil(props.tenant.purge_at));

const planForm = useForm({ plan: props.tenant.plan, billing_cycle: props.tenant.billing_cycle });
const suspendForm = useForm({ reason: 'policy', note: '' });
const cancelForm = useForm({ confirm: '', note: '' });

const tab = ref(isCancelled.value ? 'cancel' : 'plan');
const tabs = computed<TabItem[]>(() => [
    { key: 'plan', label: 'الباقة', errors: countErrors(planForm.errors, ['plan', 'billing_cycle']) },
    { key: 'status', label: 'الحالة', errors: countErrors(suspendForm.errors, ['reason', 'note', 'status']) },
    { key: 'support', label: 'الدعم' },
    { key: 'cancel', label: 'الإلغاء', errors: countErrors(cancelForm.errors, ['confirm', 'note', 'status']) },
]);
watch(
    () => cancelForm.errors,
    (e) => {
        if (Object.keys(e).length) tab.value = 'cancel';
    },
);
watch(
    () => planForm.errors,
    (e) => {
        if (Object.keys(e).length) tab.value = 'plan';
    },
);

const selectedPlan = computed(() => props.plans.find((p) => p.key === planForm.plan));
const productsOverLimit = computed(
    () => !!props.metrics && selectedPlan.value?.max_products != null && props.metrics.products > (selectedPlan.value.max_products ?? 0),
);

const opts = { preserveScroll: true };
const savePlan = () => planForm.put(`/admin/tenants/${props.tenant.id}/plan`, opts);
const suspend = () => suspendForm.post(`/admin/tenants/${props.tenant.id}/suspend`, { ...opts, onSuccess: () => suspendForm.reset('note') });
const activate = () => router.post(`/admin/tenants/${props.tenant.id}/activate`, {}, opts);
const restore = () => router.post(`/admin/tenants/${props.tenant.id}/restore`, {}, opts);
const cancel = () => cancelForm.post(`/admin/tenants/${props.tenant.id}/cancel`, { ...opts, onSuccess: () => cancelForm.reset() });
const impersonating = ref(false);
const impersonate = () =>
    router.post(`/admin/tenants/${props.tenant.id}/impersonate`, {}, { onStart: () => (impersonating.value = true), onFinish: () => (impersonating.value = false) });

const storeUrl = computed(() => (props.tenant.domain ? `${window.location.protocol}//${props.tenant.domain}${window.location.port ? `:${window.location.port}` : ''}` : null));

const inputCls = 'w-full rounded-md border border-k-300 bg-surface px-2.5 py-1.5 text-xs focus:border-c-500 focus:outline-none';
const labelCls = 'mb-1 block text-[14px] font-bold text-k-700';
const errCls = 'mt-0.5 text-[14px] text-m-600';
const card = 'rounded-lg border border-k-200 bg-surface p-3';
</script>

<template>
    <Head :title="tenant.name" />

    <AdminLayout>
        <div class="flex flex-wrap items-center gap-2">
            <Link href="/admin/tenants" class="text-xs font-bold text-k-500 hover:text-k-900">→ المتاجر</Link>
            <h1 class="text-base font-extrabold text-k-900">{{ tenant.name }}</h1>
            <span class="font-mono text-[14px] text-k-400" dir="ltr">{{ tenant.id }}</span>
            <span :class="['rounded-full px-2 py-0.5 text-[13px] font-bold', tenantStatusClass(tenant.status)]">{{ statusLabels[tenant.status] ?? tenant.status }}</span>
            <span v-if="tenant.suspended_reason" class="text-[14px] text-y-800">({{ suspendReasons[tenant.suspended_reason] ?? tenant.suspended_reason }})</span>
            <span v-if="tenant.is_demo" class="rounded bg-k-200 px-1.5 text-[13px] font-bold text-k-600">متجر تجريبي — بدون فواتير</span>
            <a v-if="storeUrl" :href="storeUrl" target="_blank" class="ms-auto rounded-md border border-k-200 bg-surface px-3 py-1 text-[14px] font-bold text-k-700 hover:bg-k-50" dir="ltr">{{ tenant.domain }} ↗</a>
        </div>

        <div v-if="isCancelled" class="rounded-lg border border-m-200 bg-m-50 px-3 py-2 text-xs font-semibold text-m-800">
            ألغي الاشتراك في {{ dateOnly(tenant.cancelled_at) }}. سيُحذف المتجر وقاعدة بياناته وملفاته نهائيًا في {{ dateOnly(tenant.purge_at) }}
            (بعد {{ Math.max(0, purgeIn ?? 0) }} يوم) ما لم تتم استعادته.
        </div>

        <div class="grid content-start items-start gap-3 lg:grid-cols-12">
            <div class="space-y-3 lg:col-span-7">
                <!-- Live numbers from the store database -->
                <div :class="card">
                    <h2 class="mb-2 text-xs font-extrabold">بيانات المتجر</h2>
                    <p v-if="!metrics" class="rounded bg-y-50 p-2 text-[14px] text-y-900">تعذر الوصول لقاعدة بيانات المتجر.</p>
                    <template v-else>
                        <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                            <div v-for="m in [
                                { l: 'المنتجات', v: metrics.products },
                                { l: 'الطلبات', v: metrics.orders },
                                { l: 'طلبات الشهر', v: metrics.orders_month },
                                { l: 'العملاء', v: metrics.customers },
                                { l: 'الموظفون', v: metrics.staff },
                                { l: 'المبيعات', v: money(metrics.sales_total) },
                            ]" :key="m.l" class="rounded-md bg-k-50 px-2 py-1.5">
                                <div class="text-[13px] text-k-500">{{ m.l }}</div>
                                <div class="text-sm font-extrabold tabular-nums">{{ m.v }}</div>
                            </div>
                        </div>
                        <dl class="mt-2 grid gap-1 text-[14px] sm:grid-cols-2">
                            <div class="flex justify-between gap-2"><dt class="text-k-500">المالك</dt><dd class="font-semibold">{{ metrics.owner?.name ?? '—' }}</dd></div>
                            <div class="flex justify-between gap-2"><dt class="text-k-500">البريد</dt><dd dir="ltr" class="truncate">{{ metrics.owner?.email ?? '—' }}</dd></div>
                            <div class="flex justify-between gap-2"><dt class="text-k-500">العملة</dt><dd>{{ metrics.currency }}</dd></div>
                            <div class="flex justify-between gap-2"><dt class="text-k-500">آخر طلب</dt><dd>{{ dateTime(metrics.last_order_at) }}</dd></div>
                            <div class="flex justify-between gap-2"><dt class="text-k-500">أُنشئ في</dt><dd>{{ dateOnly(tenant.created_at) }}</dd></div>
                            <div v-if="tenant.billing_cycle === 'yearly'" class="flex justify-between gap-2"><dt class="text-k-500">نهاية الفترة السنوية</dt><dd>{{ dateOnly(tenant.current_period_ends_at) }}</dd></div>
                        </dl>
                    </template>
                </div>

                <div :class="card">
                    <div class="mb-2 flex items-center justify-between">
                        <h2 class="text-xs font-extrabold">الفواتير</h2>
                        <Link :href="`/admin/invoices?search=${tenant.id}`" class="text-[14px] font-bold text-c-600 hover:underline">إدارة الفواتير</Link>
                    </div>
                    <table v-if="invoices.length" class="w-full text-xs">
                        <tbody class="divide-y divide-k-100">
                            <tr v-for="i in invoices" :key="i.id">
                                <td class="py-1.5 font-mono text-[14px]" dir="ltr">{{ i.number }}</td>
                                <td class="py-1.5 text-k-500">{{ i.period }}</td>
                                <td class="py-1.5 text-end font-bold tabular-nums">{{ money(i.total) }}</td>
                                <td class="py-1.5 text-end"><span :class="['rounded-full px-2 py-0.5 text-[13px] font-bold', invoiceStatusClass(i.status)]">{{ i.status_label }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="py-3 text-center text-[14px] text-k-400">لا توجد فواتير.</p>
                </div>

                <div :class="card">
                    <h2 class="mb-2 text-xs font-extrabold">سجل التدقيق لهذا المتجر</h2>
                    <ol class="space-y-1.5">
                        <li v-for="l in audit" :key="l.id" class="flex items-start gap-2 text-xs">
                            <span class="mt-1 size-2 shrink-0 rounded-full bg-c-500"></span>
                            <div class="min-w-0">
                                <span class="font-bold text-k-900">{{ l.action_label }}</span>
                                <span class="text-[14px] text-k-400"> · {{ dateTime(l.at) }} · {{ l.user }}</span>
                                <p class="text-[14px] text-k-500">{{ l.description }}</p>
                            </div>
                        </li>
                        <li v-if="!audit.length" class="text-center text-[14px] text-k-400">لا توجد إجراءات مسجلة.</li>
                    </ol>
                </div>
            </div>

            <!-- Actions: one small task per tab -->
            <div class="overflow-hidden rounded-lg border border-k-200 bg-surface lg:col-span-5">
                <div class="px-4 pt-3 pb-2"><h2 class="text-sm font-extrabold text-k-900">إجراءات</h2></div>
                <Tabs v-model="tab" :tabs="tabs" :numbered="false">
                    <template #plan>
                        <form class="space-y-2.5" @submit.prevent="savePlan">
                            <div>
                                <label :class="labelCls">الباقة</label>
                                <select v-model="planForm.plan" :class="inputCls" :disabled="isCancelled">
                                    <option v-for="p in plans" :key="p.key" :value="p.key" :disabled="!p.is_active && p.key !== tenant.plan">
                                        {{ p.name }}{{ p.is_active ? '' : ' (موقوفة)' }}
                                    </option>
                                </select>
                                <p v-if="planForm.errors.plan" :class="errCls">{{ planForm.errors.plan }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">دورة الفوترة</label>
                                <div class="flex gap-2">
                                    <label v-for="(label, key) in billingCycles" :key="key" class="flex flex-1 cursor-pointer items-center gap-2 rounded-md border px-2.5 py-1.5 text-xs" :class="planForm.billing_cycle === key ? 'border-c-500 bg-c-50' : 'border-k-200'">
                                        <input v-model="planForm.billing_cycle" type="radio" :value="key" :disabled="isCancelled" />
                                        <span class="font-semibold">{{ label }}</span>
                                        <span class="ms-auto text-[13px] text-k-500">{{ money(key === 'yearly' ? selectedPlan?.price_yearly : selectedPlan?.price_monthly) }}</span>
                                    </label>
                                </div>
                            </div>
                            <p v-if="productsOverLimit" class="rounded bg-y-50 p-2 text-[14px] text-y-900">
                                المتجر لديه {{ metrics?.products }} منتج وحد هذه الباقة {{ selectedPlan?.max_products }}؛ لن يستطيع إضافة منتجات جديدة حتى يحذف الزائد.
                            </p>
                            <button type="submit" :disabled="planForm.processing || isCancelled || !planForm.isDirty" class="rounded-md bg-c-500 px-4 py-1.5 text-xs font-bold text-white hover:bg-c-600 disabled:opacity-40">حفظ الباقة</button>
                        </form>
                    </template>

                    <template #status>
                        <div v-if="isCancelled" class="text-[14px] text-k-500">المتجر ملغي؛ استخدم تبويب «الإلغاء» للاستعادة.</div>
                        <div v-else-if="tenant.status === 'suspended'" class="space-y-2.5">
                            <p class="text-xs text-k-700">المتجر موقوف ({{ suspendReasons[tenant.suspended_reason ?? ''] ?? '—' }}). زواره يرون صفحة «المتجر غير متاح».</p>
                            <p v-if="tenant.suspended_reason === 'unpaid_invoice'" class="text-[14px] text-k-500">سيعود تلقائيًا عند تسجيل سداد الفواتير المتأخرة.</p>
                            <button type="button" class="rounded-md bg-c-500 px-4 py-1.5 text-xs font-bold text-white hover:bg-c-600" @click="activate">إعادة التفعيل</button>
                        </div>
                        <form v-else class="space-y-2.5" @submit.prevent="suspend">
                            <div>
                                <label :class="labelCls">سبب الإيقاف</label>
                                <select v-model="suspendForm.reason" :class="inputCls">
                                    <option v-for="(label, key) in suspendReasons" :key="key" :value="key">{{ label }}</option>
                                </select>
                            </div>
                            <div>
                                <label :class="labelCls">ملاحظة (تُحفظ في سجل التدقيق)</label>
                                <input v-model="suspendForm.note" type="text" maxlength="500" :class="inputCls" />
                            </div>
                            <button type="submit" :disabled="suspendForm.processing" class="rounded-md bg-y-500 px-4 py-1.5 text-xs font-bold text-kd-900 hover:bg-y-400 disabled:opacity-50">إيقاف المتجر</button>
                        </form>
                    </template>

                    <template #support>
                        <div class="space-y-2.5 text-xs">
                            <p class="text-k-700">الدخول إلى لوحة المتجر بحساب المالك لحل مشكلة دعم فني. الدخول يُسجَّل في سجل التدقيق، ويظهر للمالك شريط «جلسة دعم فني».</p>
                            <p v-if="metrics?.owner" class="text-[14px] text-k-500">ستدخل كـ <b>{{ metrics.owner.name }}</b> (<span dir="ltr">{{ metrics.owner.email }}</span>)</p>
                            <button type="button" :disabled="isCancelled || impersonating || !metrics?.owner" class="rounded-md bg-kd-800 px-4 py-1.5 font-bold text-white hover:bg-kd-900 disabled:opacity-40" @click="impersonate">
                                {{ impersonating ? 'جاري التحويل…' : 'الدخول كمالك المتجر ↗' }}
                            </button>
                        </div>
                    </template>

                    <template #cancel>
                        <div v-if="isCancelled" class="space-y-2.5 text-xs">
                            <p class="text-k-700">يمكن استعادة المتجر حتى {{ dateOnly(tenant.purge_at) }} وسيعود بكل بياناته.</p>
                            <button type="button" class="rounded-md bg-c-500 px-4 py-1.5 font-bold text-white hover:bg-c-600" @click="restore">استعادة المتجر</button>
                        </div>
                        <form v-else class="space-y-2.5" @submit.prevent="cancel">
                            <p class="rounded bg-m-50 p-2 text-[14px] font-semibold text-m-800">
                                إلغاء الاشتراك يوقف المتجر فورًا، ويُحذف نهائيًا مع قاعدة بياناته وملفاته بعد {{ retentionDays }} يومًا.
                            </p>
                            <div>
                                <label :class="labelCls">اكتب معرّف المتجر <code class="font-mono text-m-700" dir="ltr">{{ tenant.id }}</code> للتأكيد</label>
                                <input v-model="cancelForm.confirm" type="text" dir="ltr" autocomplete="off" :class="[inputCls, 'font-mono']" />
                                <p v-if="cancelForm.errors.confirm" :class="errCls">{{ cancelForm.errors.confirm }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">سبب الإلغاء (اختياري)</label>
                                <input v-model="cancelForm.note" type="text" maxlength="500" :class="inputCls" />
                            </div>
                            <button type="submit" :disabled="cancelForm.processing || cancelForm.confirm !== tenant.id" class="rounded-md bg-m-500 px-4 py-1.5 text-xs font-bold text-white hover:bg-m-600 disabled:opacity-40">
                                إلغاء الاشتراك
                            </button>
                        </form>
                    </template>
                </Tabs>
            </div>
        </div>
    </AdminLayout>
</template>
