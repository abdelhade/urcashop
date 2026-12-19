<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AreaChart, { type AreaPoint } from '@/Components/charts/AreaChart.vue';
import DonutChart from '@/Components/charts/DonutChart.vue';
import HBarChart, { type BarItem } from '@/Components/charts/HBarChart.vue';
import { dateOnly, dateTime, money, tenantStatusClass } from '@/composables/usePlatform';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { CMYK } from '@/theme';

interface AuditRow {
    id: number;
    action_label: string;
    description: string;
    tenant_id: string | null;
    user: string;
    at: string;
}

const props = defineProps<{
    stats: {
        tenants: number;
        active: number;
        suspended: number;
        cancelled: number;
        new_month: number;
        paid_share: number;
        mrr: number;
        open_amount: number;
        overdue: number;
        collected_month: number;
        currency: string;
    };
    charts: { signups: AreaPoint[]; plans: BarItem[]; statuses: { active: number; suspended: number; cancelled: number } };
    recentTenants: { id: string; name: string; plan: string; status: string; created_at: string }[];
    recentAudit: AuditRow[];
    statusLabels: Record<string, string>;
}>();

const kpis = computed(() => [
    { label: 'المتاجر', value: props.stats.tenants, sub: `${props.stats.new_month} جديد هذا الشهر`, bar: 'bg-c-500', text: 'text-k-900' },
    { label: 'نشطة', value: props.stats.active, sub: `${props.stats.suspended} موقوف · ${props.stats.cancelled} ملغي`, bar: 'bg-c-500', text: 'text-c-700' },
    { label: 'الإيراد الشهري المتكرر', value: money(props.stats.mrr), sub: `${props.stats.currency} · من الاشتراكات`, bar: 'bg-y-500', text: 'text-k-900' },
    { label: 'على باقة مدفوعة', value: `${props.stats.paid_share}%`, sub: 'الهدف 15% (PRD)', bar: 'bg-y-500', text: 'text-k-900' },
    { label: 'مستحقات مفتوحة', value: money(props.stats.open_amount), sub: `${props.stats.overdue} فاتورة متأخرة`, bar: 'bg-m-500', text: props.stats.overdue ? 'text-m-600' : 'text-k-900' },
    { label: 'محصّل هذا الشهر', value: money(props.stats.collected_month), sub: props.stats.currency, bar: 'bg-k-800', text: 'text-k-900' },
]);

const statusItems = computed(() => [
    { label: 'نشط', value: props.charts.statuses.active, color: CMYK.cyan },
    { label: 'موقوف', value: props.charts.statuses.suspended, color: CMYK.yellow },
    { label: 'ملغي', value: props.charts.statuses.cancelled, color: CMYK.magenta },
]);

const signupTotals = computed(() => props.charts.signups.reduce((acc, p) => ({ a: acc.a + p.a, b: acc.b + p.b }), { a: 0, b: 0 }));
</script>

<template>
    <Head title="لوحة المنصة" />

    <AdminLayout>
        <div class="flex items-center gap-2">
            <h1 class="text-base font-extrabold text-k-900">نظرة عامة على المنصة</h1>
            <Link href="/admin/invoices" class="ms-auto rounded-md border border-k-300 bg-surface px-3 py-1 text-[13px] font-bold text-k-700 hover:bg-k-50">الفواتير</Link>
            <Link href="/admin/tenants" class="rounded-md bg-c-500 px-3 py-1 text-[13px] font-bold text-white hover:bg-c-600">إدارة المتاجر</Link>
        </div>

        <section class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
            <div v-for="kpi in kpis" :key="kpi.label" class="relative overflow-hidden rounded-lg border border-k-200 bg-surface px-3 py-2">
                <span class="absolute inset-x-0 top-0 h-0.5" :class="kpi.bar"></span>
                <div class="text-[13px] font-semibold text-k-500">{{ kpi.label }}</div>
                <div class="mt-0.5 text-xl font-extrabold leading-none tabular-nums" :class="kpi.text">{{ kpi.value }}</div>
                <div class="mt-1 truncate text-[12px] text-k-400">{{ kpi.sub }}</div>
            </div>
        </section>

        <section class="grid min-h-[15rem] flex-1 grid-cols-1 gap-2 lg:grid-cols-12">
            <div class="flex min-h-[15rem] flex-col rounded-lg border border-k-200 bg-surface p-3 lg:col-span-6">
                <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-xs font-extrabold">التسجيلات والإلغاءات — آخر 30 يومًا</h2>
                    <div class="flex items-center gap-3 text-[12px] text-k-500">
                        <span class="flex items-center gap-1"><i class="inline-block size-2 rounded-full bg-c-500"></i>متاجر جديدة <b class="text-k-800">{{ signupTotals.a }}</b></span>
                        <span class="flex items-center gap-1"><i class="inline-block size-2 rounded-full bg-m-500"></i>إلغاءات <b class="text-k-800">{{ signupTotals.b }}</b></span>
                    </div>
                </div>
                <div class="min-h-0 flex-1">
                    <AreaChart :data="charts.signups" a-label="متاجر جديدة" b-label="إلغاءات" />
                </div>
            </div>
            <div class="flex min-h-[15rem] flex-col rounded-lg border border-k-200 bg-surface p-3 lg:col-span-3">
                <h2 class="mb-1 text-xs font-extrabold">حالة المتاجر</h2>
                <div class="min-h-0 flex-1"><DonutChart :items="statusItems" center-label="متجر" /></div>
            </div>
            <div class="flex min-h-[15rem] flex-col rounded-lg border border-k-200 bg-surface p-3 lg:col-span-3">
                <h2 class="mb-1 text-xs font-extrabold">المتاجر حسب الباقة</h2>
                <div class="min-h-0 flex-1"><HBarChart :items="charts.plans" /></div>
            </div>
        </section>

        <section class="grid grid-cols-1 gap-2 lg:grid-cols-12">
            <div class="overflow-hidden rounded-lg border border-k-200 bg-surface lg:col-span-5">
                <div class="flex items-center justify-between border-b border-k-100 px-3 py-2">
                    <h2 class="text-xs font-extrabold">أحدث المتاجر</h2>
                    <Link href="/admin/tenants" class="text-[13px] font-bold text-c-600 hover:underline">الكل</Link>
                </div>
                <ul class="divide-y divide-k-100 text-xs">
                    <li v-for="t in recentTenants" :key="t.id">
                        <Link :href="`/admin/tenants/${t.id}`" class="flex items-center gap-2 px-3 py-1.5 hover:bg-k-50">
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-bold text-k-900">{{ t.name }}</span>
                                <span class="font-mono text-[12px] text-k-400" dir="ltr">{{ t.id }}</span>
                            </span>
                            <span class="rounded bg-y-100 px-1.5 text-[12px] font-bold uppercase text-k-700">{{ t.plan }}</span>
                            <span :class="['rounded-full px-2 py-0.5 text-[12px] font-bold', tenantStatusClass(t.status)]">{{ statusLabels[t.status] ?? t.status }}</span>
                            <span class="w-20 text-end text-[12px] text-k-400">{{ dateOnly(t.created_at) }}</span>
                        </Link>
                    </li>
                    <li v-if="!recentTenants.length" class="px-3 py-6 text-center text-k-400">لا توجد متاجر بعد.</li>
                </ul>
            </div>

            <div class="overflow-hidden rounded-lg border border-k-200 bg-surface lg:col-span-7">
                <div class="flex items-center justify-between border-b border-k-100 px-3 py-2">
                    <h2 class="text-xs font-extrabold">آخر إجراءات المديرين</h2>
                    <Link href="/admin/audit" class="text-[13px] font-bold text-c-600 hover:underline">سجل التدقيق</Link>
                </div>
                <ul class="divide-y divide-k-100 text-xs">
                    <li v-for="l in recentAudit" :key="l.id" class="flex items-center gap-2 px-3 py-1.5">
                        <span class="shrink-0 rounded bg-k-100 px-1.5 py-0.5 text-[12px] font-bold text-k-700">{{ l.action_label }}</span>
                        <span class="min-w-0 flex-1 truncate text-k-700">{{ l.description }}</span>
                        <Link v-if="l.tenant_id" :href="`/admin/tenants/${l.tenant_id}`" class="font-mono text-[12px] text-c-700 hover:underline" dir="ltr">{{ l.tenant_id }}</Link>
                        <span class="w-24 shrink-0 text-end text-[12px] text-k-400">{{ dateTime(l.at) }}</span>
                    </li>
                    <li v-if="!recentAudit.length" class="px-3 py-6 text-center text-k-400">لا توجد إجراءات مسجلة بعد.</li>
                </ul>
            </div>
        </section>
    </AdminLayout>
</template>
