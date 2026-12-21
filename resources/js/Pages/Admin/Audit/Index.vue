<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { dateTime } from '@/composables/usePlatform';
import AdminLayout from '@/Layouts/AdminLayout.vue';

const props = defineProps<{
    logs: {
        data: { id: number; action: string; action_label: string; description: string; tenant_id: string | null; user: string; ip: string | null; at: string }[];
        links: { url: string | null; label: string; active: boolean }[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { action: string; tenant: string };
    actionLabels: Record<string, string>;
}>();

const action = ref(props.filters.action);
const tenant = ref(props.filters.tenant);

function apply() {
    router.get('/admin/audit', { action: action.value || undefined, tenant: tenant.value || undefined }, { preserveState: true });
}

const inputCls = 'rounded-md border border-k-200 bg-surface px-2 py-1 text-xs focus:border-c-500 focus:outline-none';
</script>

<template>
    <Head title="سجل التدقيق" />

    <AdminLayout>
        <div class="flex flex-wrap items-center gap-2">
            <div class="me-auto">
                <h1 class="text-base font-extrabold text-k-900">سجل التدقيق</h1>
                <p class="text-[14px] text-k-500">كل إجراءات مديري المنصة والمهام المجدولة — للقراءة فقط</p>
            </div>
            <form class="flex flex-wrap items-center gap-1.5" @submit.prevent="apply">
                <select v-model="action" :class="inputCls" @change="apply">
                    <option value="">كل الإجراءات</option>
                    <option v-for="(label, key) in actionLabels" :key="key" :value="key">{{ label }}</option>
                </select>
                <input v-model="tenant" type="search" dir="ltr" placeholder="tenant id" :class="[inputCls, 'w-36']" />
                <button type="submit" class="rounded-md bg-kd-800 px-3 py-1 text-xs font-bold text-white">تصفية</button>
            </form>
        </div>

        <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-lg border border-k-200 bg-surface">
            <div class="min-h-0 flex-1 overflow-auto">
                <table class="w-full text-xs">
                    <thead class="sticky top-0 bg-k-50 text-[14px] text-k-500">
                        <tr>
                            <th class="px-3 py-2 text-start font-semibold">الوقت</th>
                            <th class="px-3 py-2 text-start font-semibold">الإجراء</th>
                            <th class="px-3 py-2 text-start font-semibold">التفاصيل</th>
                            <th class="px-3 py-2 text-start font-semibold">المتجر</th>
                            <th class="px-3 py-2 text-start font-semibold">بواسطة</th>
                            <th class="px-3 py-2 text-start font-semibold">IP</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-k-100">
                        <tr v-for="l in logs.data" :key="l.id" class="hover:bg-k-50/70">
                            <td class="whitespace-nowrap px-3 py-1.5 text-k-500">{{ dateTime(l.at) }}</td>
                            <td class="px-3 py-1.5"><span class="rounded bg-k-100 px-1.5 py-0.5 text-[13px] font-bold text-k-700">{{ l.action_label }}</span></td>
                            <td class="px-3 py-1.5 text-k-700">{{ l.description }}</td>
                            <td class="px-3 py-1.5">
                                <Link v-if="l.tenant_id" :href="`/admin/tenants/${l.tenant_id}`" class="font-mono text-[14px] text-c-700 hover:underline" dir="ltr">{{ l.tenant_id }}</Link>
                                <span v-else class="text-k-300">—</span>
                            </td>
                            <td class="px-3 py-1.5 text-k-600">{{ l.user }}</td>
                            <td class="px-3 py-1.5 font-mono text-[13px] text-k-400" dir="ltr">{{ l.ip ?? '—' }}</td>
                        </tr>
                        <tr v-if="!logs.data.length">
                            <td colspan="6" class="px-3 py-10 text-center text-k-500">لا توجد سجلات.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="logs.total" class="flex flex-wrap items-center justify-between gap-2 border-t border-k-200 bg-k-50 px-3 py-1.5 text-[14px] text-k-500">
                <span>عرض {{ logs.from }}–{{ logs.to }} من {{ logs.total }}</span>
                <nav v-if="logs.links.length > 3" class="flex flex-wrap items-center gap-1" dir="ltr">
                    <template v-for="(l, i) in logs.links" :key="i">
                        <Link v-if="l.url" :href="l.url" preserve-scroll :class="['min-w-6 rounded px-2 py-0.5 text-center font-semibold', l.active ? 'bg-c-500 text-white' : 'text-k-700 hover:bg-k-200']" v-html="l.label" />
                        <span v-else class="min-w-6 px-2 py-0.5 text-center text-k-300" v-html="l.label" />
                    </template>
                </nav>
            </div>
        </div>
    </AdminLayout>
</template>
