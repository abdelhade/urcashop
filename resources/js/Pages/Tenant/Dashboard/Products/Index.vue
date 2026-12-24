<script setup lang="ts">
import { Head, InfiniteScroll, Link, router, usePage } from '@inertiajs/vue3';
import LoadingMore from '@/Components/LoadingMore.vue';
import SyncModal, { type SyncSettings } from '@/Components/SyncModal.vue';
import { computed, reactive, ref, watch } from 'vue';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import type { AppPageProps } from '@/types';

interface VariantItem {
    id: number;
    title: string;
    sku: string;
    price: string;
    compare_at_price: string | null;
    stock: number;
    low_stock_threshold: number;
    is_default: boolean;
    external_source: string | null;
}

interface ProductItem {
    id: number;
    name: string;
    slug: string;
    status: 'draft' | 'active' | 'archived';
    track_inventory: boolean;
    category?: { id: number; name: string } | null;
    variants: VariantItem[];
    primary_image?: { url: string } | null;
}

const props = defineProps<{
    products: {
        data: ProductItem[];
    };
    productsTotal: number;
    categories: { id: number; name: string }[];
    filters: {
        search: string;
        status: string;
        category_id: string | number | null;
    };
    planUsage: {
        used: number;
        limit: number | null;
        plan_name: string;
    };
    syncPrograms: Record<string, string>;
    syncSettings: Record<string, SyncSettings>;
}>();

const syncMenuOpen = ref(false);
const syncProgram = ref<string | null>(null);

function openSync(program: string) {
    syncMenuOpen.value = false;
    syncProgram.value = program;
}

function syncedFrom(p: ProductItem): string | null {
    const source = p.variants.find((v) => v.external_source)?.external_source;
    return source ? (props.syncPrograms[source] ?? source) : null;
}

const page = usePage<AppPageProps>();
const currency = computed(() => page.props.tenant?.currency || 'EGP');

const search = ref(props.filters.search || '');
const statusFilter = ref(props.filters.status || '');
const categoryFilter = ref(props.filters.category_id || '');

const quickStocks = reactive<Record<number, number>>({});
watch(
    () => props.products.data,
    (rows) => {
        for (const prod of rows) {
            for (const v of prod.variants) {
                quickStocks[v.id] = v.stock;
            }
        }
    },
    { immediate: true, deep: true },
);

function applyFilters() {
    router.get(
        '/dashboard/products',
        {
            search: search.value || undefined,
            status: statusFilter.value || undefined,
            category_id: categoryFilter.value || undefined,
        },
        { preserveState: true },
    );
}

function saveQuickStock(variantId: number) {
    router.patch(
        `/dashboard/variants/${variantId}/stock`,
        { stock: quickStocks[variantId] },
        { preserveScroll: true },
    );
}

function archiveProduct(product: ProductItem) {
    if (confirm(`هل تريد أرشفة المنتج "${product.name}"؟`)) {
        router.delete(`/dashboard/products/${product.id}`, { preserveScroll: true });
    }
}

function statusLabel(status: string) {
    if (status === 'active') return { text: 'نشط', cls: 'bg-c-50 text-c-700' };
    if (status === 'draft') return { text: 'مسودة', cls: 'bg-y-50 text-y-700' };
    return { text: 'مؤرشف', cls: 'bg-k-100 text-k-600' };
}

function priceRange(p: ProductItem): string {
    const prices = p.variants.map((v) => Number(v.price));
    if (!prices.length) return '—';
    const min = Math.min(...prices);
    const max = Math.max(...prices);
    const f = (n: number) => n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return min === max ? f(min) : `${f(min)} – ${f(max)}`;
}

function totalStock(p: ProductItem): number {
    return p.variants.reduce((sum, v) => sum + v.stock, 0);
}

const inputCls =
    'rounded-md border border-k-200 bg-surface px-2 py-1 text-xs focus:border-c-500 focus:outline-none focus:ring-1 focus:ring-c-500';
</script>

<template>
    <Head title="المنتجات والمخزون" />

    <DashboardLayout>
        <div class="flex flex-wrap items-center gap-2">
            <div class="ms-0 me-auto">
                <h1 class="text-base font-extrabold leading-tight text-k-900">المنتجات والمخزون</h1>
                <p class="text-[14px] text-k-500">
                    الباقة {{ planUsage.plan_name }} —
                    <strong>{{ planUsage.used }}</strong>
                    <template v-if="planUsage.limit !== null"> / {{ planUsage.limit }} منتج</template>
                    <template v-else> منتج (غير محدود)</template>
                </p>
            </div>

            <form class="flex flex-wrap items-center gap-1.5" @submit.prevent="applyFilters">
                <input v-model="search" type="search" placeholder="بحث بالاسم أو SKU…" :class="[inputCls, 'w-48']" />
                <select v-model="statusFilter" :class="inputCls">
                    <option value="">كل الحالات</option>
                    <option value="active">نشط</option>
                    <option value="draft">مسودة</option>
                    <option value="archived">مؤرشف</option>
                </select>
                <select v-model="categoryFilter" :class="inputCls">
                    <option value="">كل التصنيفات</option>
                    <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
                <button type="submit" class="rounded-md bg-kd-800 px-3 py-1 text-xs font-bold text-white hover:bg-kd-900">
                    تصفية
                </button>
            </form>

            <div class="relative">
                <button
                    type="button"
                    class="rounded-md border border-k-200 bg-surface px-3 py-1.5 text-xs font-bold text-k-700 hover:bg-k-100"
                    aria-haspopup="menu"
                    :aria-expanded="syncMenuOpen"
                    @click="syncMenuOpen = !syncMenuOpen"
                >
                    مزامنة ▾
                </button>
                <template v-if="syncMenuOpen">
                    <div class="fixed inset-0 z-20" @click="syncMenuOpen = false"></div>
                    <div role="menu" class="absolute end-0 z-30 mt-1 min-w-40 overflow-hidden rounded-md border border-k-200 bg-surface py-1 shadow-lg">
                        <div class="px-3 py-1 text-[12px] text-k-400">اختر البرنامج</div>
                        <button
                            v-for="(label, key) in syncPrograms"
                            :key="key"
                            type="button"
                            role="menuitem"
                            class="block w-full px-3 py-1.5 text-start text-xs font-semibold text-k-800 hover:bg-k-100"
                            @click="openSync(String(key))"
                        >
                            {{ label }}
                        </button>
                    </div>
                </template>
            </div>

            <Link
                href="/dashboard/products/create"
                class="rounded-md bg-c-500 px-3 py-1.5 text-xs font-bold text-white hover:bg-c-600"
            >
                + منتج جديد
            </Link>
        </div>

        <SyncModal
            v-if="syncProgram"
            :program="syncProgram"
            :program-name="syncPrograms[syncProgram]"
            :settings="syncSettings[syncProgram]"
            @close="syncProgram = null"
        />

        <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-lg border border-k-200 bg-surface">
            <InfiniteScroll data="products" preserve-url class="min-h-0 flex-1 overflow-auto">
                <table class="w-full text-xs">
                    <thead class="sticky top-0 z-10 bg-k-50 text-[14px] text-k-500">
                        <tr class="text-start">
                            <th class="px-3 py-2 text-start font-semibold">المنتج</th>
                            <th class="px-3 py-2 text-start font-semibold">الحالة</th>
                            <th class="px-3 py-2 text-start font-semibold">السعر ({{ currency }})</th>
                            <th class="px-3 py-2 text-start font-semibold">إجمالي المخزون</th>
                            <th class="px-3 py-2 text-start font-semibold">المتغيرات (تعديل سريع للمخزون)</th>
                            <th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-k-100">
                        <tr v-for="p in products.data" :key="p.id" class="align-top hover:bg-k-50/60">
                            <td class="px-3 py-1.5">
                                <div class="flex items-center gap-2">
                                    <div
                                        class="flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded bg-k-100 text-[12px] text-k-400"
                                    >
                                        <img v-if="p.primary_image" :src="p.primary_image.url" :alt="p.name" class="h-full w-full object-contain" />
                                        <span v-else>—</span>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="truncate font-bold text-k-900">{{ p.name }}</div>
                                        <div class="truncate text-[14px] text-k-500">
                                            {{ p.category?.name || 'بدون تصنيف' }}
                                            <template v-if="syncedFrom(p)">
                                                · <span class="font-semibold text-c-600">{{ syncedFrom(p) }}</span>
                                            </template>
                                            <template v-if="p.status === 'active'">
                                                ·
                                                <a :href="`/products/${p.slug}`" target="_blank" class="text-c-600 hover:underline">عرض ↗</a>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-1.5">
                                <span :class="['rounded-full px-2 py-0.5 text-[13px] font-bold', statusLabel(p.status).cls]">
                                    {{ statusLabel(p.status).text }}
                                </span>
                            </td>
                            <td class="px-3 py-1.5 font-semibold tabular-nums text-k-800" dir="ltr">
                                <div class="text-end">{{ priceRange(p) }}</div>
                            </td>
                            <td class="px-3 py-1.5 font-bold tabular-nums text-k-800">
                                <template v-if="p.track_inventory">{{ totalStock(p) }}</template>
                                <span v-else class="font-normal text-k-400">غير متتبَّع</span>
                            </td>
                            <td class="px-3 py-1.5">
                                <div class="flex flex-wrap gap-1.5">
                                    <form
                                        v-for="v in p.variants"
                                        :key="v.id"
                                        class="flex items-center gap-1 rounded-md border border-k-200 bg-k-50 py-0.5 ps-2 pe-0.5"
                                        @submit.prevent="saveQuickStock(v.id)"
                                    >
                                        <span class="max-w-[7rem] truncate text-[14px] text-k-600" :title="`${v.title} · ${v.sku}`">
                                            {{ v.title === 'Default' || v.title === 'افتراضي' ? v.sku : v.title }}
                                        </span>
                                        <input
                                            v-model.number="quickStocks[v.id]"
                                            type="number"
                                            min="0"
                                            :class="[
                                                'w-14 rounded border bg-surface px-1.5 py-0.5 text-center text-xs tabular-nums focus:outline-none focus:ring-1 focus:ring-c-500',
                                                v.stock === 0
                                                    ? 'border-m-300 text-m-700'
                                                    : v.stock <= v.low_stock_threshold
                                                      ? 'border-(color:--color-y-400) text-y-700'
                                                      : 'border-k-200',
                                            ]"
                                        />
                                        <button
                                            type="submit"
                                            class="rounded bg-kd-800 px-1.5 py-0.5 text-[13px] font-bold text-white hover:bg-kd-900"
                                            :disabled="quickStocks[v.id] === v.stock"
                                            :class="{ 'opacity-30': quickStocks[v.id] === v.stock }"
                                        >
                                            حفظ
                                        </button>
                                    </form>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-1.5 text-end">
                                <Link :href="`/dashboard/products/${p.id}/edit`" class="rounded border border-k-200 px-2 py-0.5 text-[14px] font-semibold text-k-700 hover:bg-k-100">
                                    تعديل
                                </Link>
                                <button
                                    v-if="p.status !== 'archived'"
                                    type="button"
                                    class="ms-1 rounded border border-m-200 px-2 py-0.5 text-[14px] font-semibold text-m-600 hover:bg-m-50"
                                    @click="archiveProduct(p)"
                                >
                                    أرشفة
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!products.data.length">
                            <td colspan="6" class="px-3 py-10 text-center text-k-500">لا توجد منتجات مطابقة.</td>
                        </tr>
                    </tbody>
                </table>
                <template #loading><LoadingMore /></template>
            </InfiniteScroll>

            <div v-if="productsTotal" class="border-t border-k-200 bg-k-50 px-3 py-1.5 text-[14px] text-k-500">
                عرض {{ products.data.length }} من {{ productsTotal.toLocaleString('en-US') }}
            </div>
        </div>
    </DashboardLayout>
</template>
