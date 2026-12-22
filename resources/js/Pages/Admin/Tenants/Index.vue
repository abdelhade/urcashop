<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { dateOnly, daysUntil, tenantStatusClass } from '@/composables/usePlatform';
import AdminLayout from '@/Layouts/AdminLayout.vue';

interface TenantRow {
    id: string;
    name: string;
    domain: string | null;
    owner_email: string | null;
    plan: string;
    billing_cycle: string;
    status: string;
    suspended_reason: string | null;
    is_demo: boolean;
    created_at: string;
    purge_at: string | null;
    open_invoices: number;
}

const props = defineProps<{
    tenants: { data: TenantRow[]; links: { url: string | null; label: string; active: boolean }[]; from: number | null; to: number | null; total: number };
    filters: { status: string; plan: string; search: string };
    statusLabels: Record<string, string>;
    plans: Record<string, string>;
    statusCounts: Record<string, number>;
}>();

const search = ref(props.filters.search);
const plan = ref(props.filters.plan);
const total = computed(() => Object.values(props.statusCounts).reduce((a, b) => a + Number(b), 0));

function apply(status = props.filters.status) {
    router.get('/admin/tenants', { status: status || undefined, plan: plan.value || undefined, search: search.value || undefined }, { preserveState: true });
}

const inputCls = 'rounded-md border border-k-200 bg-surface px-2 py-1 text-xs focus:border-c-500 focus:outline-none';
</script>

<template>
    <Head title="المتاجر" />

    <AdminLayout>
        <div class="flex flex-wrap items-center gap-2">
            <div class="me-auto">
                <h1 class="text-base font-extrabold text-k-900">المتاجر</h1>
                <p class="text-[14px] text-k-500">إيقاف وتفعيل، تغيير الباقة، الدخول للدعم، والإلغاء مع الاحتفاظ 30 يومًا</p>
            </div>
            <form class="flex flex-wrap items-center gap-1.5" @submit.prevent="apply()">
                <input v-model="search" type="search" placeholder="الاسم، المعرّف أو النطاق…" :class="[inputCls, 'w-52']" />
                <select v-model="plan" :class="inputCls" @change="apply()">
                    <option value="">كل الباقات</option>
                    <option v-for="(label, key) in plans" :key="key" :value="key">{{ label }}</option>
                </select>
                <button type="submit" class="rounded-md bg-kd-800 px-3 py-1 text-xs font-bold text-white hover:bg-kd-900">بحث</button>
            </form>
        </div>

        <div class="flex flex-wrap gap-1.5">
            <button type="button" :class="['rounded-full px-3 py-1 text-[14px] font-bold', !filters.status ? 'bg-c-500 text-white' : 'bg-surface text-k-600 hover:bg-k-200']" @click="apply('')">
                الكل <span class="opacity-70">{{ total }}</span>
            </button>
            <button
                v-for="(label, key) in statusLabels"
                :key="key"
                type="button"
                :class="['rounded-full px-3 py-1 text-[14px] font-bold', filters.status === key ? 'bg-c-500 text-white' : 'bg-surface text-k-600 hover:bg-k-200']"
                @click="apply(String(key))"
            >
                {{ label }} <span class="opacity-70">{{ statusCounts[key] ?? 0 }}</span>
            </button>
        </div>

        <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-lg border border-k-200 bg-surface">
            <div class="min-h-0 flex-1 overflow-auto">
                <table class="w-full text-xs">
                    <thead class="sticky top-0 bg-k-50 text-[14px] text-k-500">
                        <tr>
                            <th class="px-3 py-2 text-start font-semibold">المتجر</th>
                            <th class="px-3 py-2 text-start font-semibold">النطاق</th>
                            <th class="px-3 py-2 text-start font-semibold">بريد الأدمن</th>
                            <th class="px-3 py-2 text-start font-semibold">الباقة</th>
                            <th class="px-3 py-2 text-start font-semibold">الحالة</th>
                            <th class="px-3 py-2 text-center font-semibold">فواتير مفتوحة</th>
                            <th class="px-3 py-2 text-start font-semibold">تاريخ الإنشاء</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-k-100">
                        <tr v-for="t in tenants.data" :key="t.id" class="cursor-pointer hover:bg-k-50/70" @click="router.visit(`/admin/tenants/${t.id}`)">
                            <td class="px-3 py-2">
                                <Link :href="`/admin/tenants/${t.id}`" class="font-bold text-k-900 hover:text-c-700" @click.stop>{{ t.name }}</Link>
                                <span v-if="t.is_demo" class="ms-1 rounded bg-k-100 px-1 text-[12px] font-bold text-k-500">تجريبي</span>
                                <div class="font-mono text-[13px] text-k-400" dir="ltr">{{ t.id }}</div>
                            </td>
                            <td class="px-3 py-2 font-mono text-[14px] text-k-600" dir="ltr">{{ t.domain ?? '—' }}</td>
                            <td class="px-3 py-2 text-[14px] text-k-600" dir="ltr">{{ t.owner_email ?? '—' }}</td>
                            <td class="px-3 py-2">
                                <div class="font-semibold">{{ plans[t.plan] ?? t.plan }}</div>
                                <div class="text-[13px] text-k-400">{{ t.billing_cycle === 'yearly' ? 'سنوي' : 'شهري' }}</div>
                            </td>
                            <td class="px-3 py-2">
                                <span :class="['rounded-full px-2 py-0.5 text-[13px] font-bold', tenantStatusClass(t.status)]">{{ statusLabels[t.status] ?? t.status }}</span>
                                <div v-if="t.status === 'cancelled' && t.purge_at" class="mt-0.5 text-[13px] text-m-600">حذف نهائي بعد {{ Math.max(0, daysUntil(t.purge_at) ?? 0) }} يوم</div>
                                <div v-else-if="t.suspended_reason === 'unpaid_invoice'" class="mt-0.5 text-[13px] text-y-800">فاتورة غير مدفوعة</div>
                            </td>
                            <td class="px-3 py-2 text-center">
                                <span v-if="t.open_invoices" class="rounded-full bg-m-50 px-2 py-0.5 text-[13px] font-bold text-m-700">{{ t.open_invoices }}</span>
                                <span v-else class="text-k-300">—</span>
                            </td>
                            <td class="px-3 py-2 text-k-500">{{ dateOnly(t.created_at) }}</td>
                        </tr>
                        <tr v-if="!tenants.data.length">
                            <td colspan="7" class="px-3 py-10 text-center text-k-500">لا توجد متاجر مطابقة.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="tenants.total" class="flex flex-wrap items-center justify-between gap-2 border-t border-k-200 bg-k-50 px-3 py-1.5 text-[14px] text-k-500">
                <span>عرض {{ tenants.from }}–{{ tenants.to }} من {{ tenants.total }}</span>
                <nav v-if="tenants.links.length > 3" class="flex flex-wrap items-center gap-1" dir="ltr">
                    <template v-for="(l, i) in tenants.links" :key="i">
                        <Link v-if="l.url" :href="l.url" preserve-scroll :class="['min-w-6 rounded px-2 py-0.5 text-center font-semibold', l.active ? 'bg-c-500 text-white' : 'text-k-700 hover:bg-k-200']" v-html="l.label" />
                        <span v-else class="min-w-6 px-2 py-0.5 text-center text-k-300" v-html="l.label" />
                    </template>
                </nav>
            </div>
        </div>
    </AdminLayout>
</template>
