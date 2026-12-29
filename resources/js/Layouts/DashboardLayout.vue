<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import type { AppPageProps } from '@/types';

interface LowStockAlert {
    id: string;
    product_name: string;
    sku: string;
    available: number;
    threshold: number;
    time: string;
}

const page = usePage<AppPageProps>();
const tenant = computed(() => page.props.tenant);
const user = computed(() => page.props.auth.user);
const flash = computed(() => page.props.flash);

const menuOpen = ref(false);
const currentItem = computed(() => navItems.find((i) => i.match(page.url)) ?? navItems[0]);
const liveAlerts = ref<LowStockAlert[]>([]);
const alertsOpen = ref(false);

const navItems = [
    { label: 'نظرة عامة', href: '/dashboard', dot: 'bg-c-500', match: (url: string) => url === '/dashboard' || url.startsWith('/dashboard?') },
    { label: 'الطلبات', href: '/dashboard/orders', dot: 'bg-c-500', match: (url: string) => url.startsWith('/dashboard/orders') },
    { label: 'المنتجات والمخزون', href: '/dashboard/products', dot: 'bg-m-500', match: (url: string) => url.startsWith('/dashboard/products') },
    { label: 'التصنيفات', href: '/dashboard/categories', dot: 'bg-y-500', match: (url: string) => url.startsWith('/dashboard/categories') },
    { label: 'الشحن', href: '/dashboard/shipping', dot: 'bg-k-400', match: (url: string) => url.startsWith('/dashboard/shipping') },
    { label: 'طرق الدفع', href: '/dashboard/payments', dot: 'bg-k-400', match: (url: string) => url.startsWith('/dashboard/payments') },
    { label: 'واجهة المتجر', href: '/dashboard/storefront', dot: 'bg-m-500', match: (url: string) => url.startsWith('/dashboard/storefront') },
    { label: 'الباقة والفوترة', href: '/dashboard/billing', dot: 'bg-y-500', match: (url: string) => url.startsWith('/dashboard/billing') },
];

let channelName: string | null = null;

onMounted(() => {
    if (!window.Echo || !tenant.value?.id) {
        return;
    }

    channelName = `tenant.${tenant.value.id}.orders`;
    window.Echo.private(channelName).listen(
        '.low-stock.detected',
        (payload: { product_name: string; sku: string; available: number; threshold: number }) => {
            liveAlerts.value.unshift({
                id: `${Date.now()}-${payload.sku}`,
                product_name: payload.product_name,
                sku: payload.sku,
                available: payload.available,
                threshold: payload.threshold,
                time: new Date().toLocaleTimeString('ar-EG'),
            });
            alertsOpen.value = true;
        },
    );
});

onBeforeUnmount(() => {
    if (window.Echo && channelName) {
        window.Echo.leave(channelName);
    }
});

function logout() {
    router.post('/logout');
}
</script>

<template>
    <div class="dash-scale flex h-screen overflow-hidden bg-k-100 text-k-800">
        <!-- Sidebar (desktop) -->
        <aside class="k-fixed hidden w-44 shrink-0 flex-col bg-kd-800 text-k-100 lg:flex">
            <!-- CMYK brand bar -->
            <div class="flex h-1">
                <span class="flex-1 bg-c-500"></span>
                <span class="flex-1 bg-m-500"></span>
                <span class="flex-1 bg-y-500"></span>
                <span class="flex-1 bg-k-400"></span>
            </div>

            <div class="border-b border-white/10 px-3 py-3">
                <div class="truncate text-sm font-extrabold text-white">{{ tenant?.name || 'لوحة المتجر' }}</div>
                <div class="mt-1 flex items-center gap-1.5 text-[13px] text-k-300">
                    <span class="truncate font-mono">{{ tenant?.id }}</span>
                    <span class="rounded bg-y-500 px-1.5 py-px font-bold uppercase text-kd-800">{{ tenant?.plan }}</span>
                </div>
            </div>

            <nav class="flex-1 space-y-0.5 p-2">
                <Link
                    v-for="item in navItems"
                    :key="item.href"
                    :href="item.href"
                    class="flex items-center gap-2 rounded-md border-s-2 px-2.5 py-1.5 text-xs font-semibold transition"
                    :class="
                        item.match($page.url)
                            ? 'border-c-500 bg-white/10 text-white'
                            : 'border-transparent text-k-300 hover:bg-white/5 hover:text-white'
                    "
                >
                    <i class="inline-block size-1.5 rounded-full" :class="item.dot"></i>
                    <span class="truncate">{{ item.label }}</span>
                </Link>

                <a
                    href="/"
                    target="_blank"
                    class="mt-3 flex items-center justify-between rounded-md px-2.5 py-1.5 text-xs font-medium text-k-400 transition hover:bg-white/5 hover:text-white"
                >
                    <span>معاينة المتجر</span>
                    <span>↗</span>
                </a>
            </nav>

            <div class="border-t border-white/10 px-3 py-2 text-[13px] text-k-400">
                {{ tenant?.currency }} · UrcaShop
            </div>
        </aside>

        <!-- Main column -->
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="relative z-20 flex h-12 shrink-0 items-center gap-2 border-b border-k-200 bg-surface px-3">
                <!-- mobile nav -->
                <div class="relative lg:hidden">
                    <button
                        type="button"
                        class="flex items-center gap-1.5 rounded-md bg-kd-800 px-2.5 py-1 text-[14px] font-bold text-white"
                        :aria-expanded="menuOpen"
                        @click="menuOpen = !menuOpen"
                    >
                        <i class="inline-block size-1.5 rounded-full" :class="currentItem.dot"></i>
                        <span>{{ currentItem.label }}</span>
                        <svg class="size-3 transition" :class="menuOpen ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06z" clip-rule="evenodd" />
                        </svg>
                    </button>

                    <template v-if="menuOpen">
                        <div class="fixed inset-0 z-30" @click="menuOpen = false"></div>
                        <nav class="absolute start-0 top-full z-40 mt-1 w-52 space-y-0.5 rounded-lg border border-k-200 bg-surface p-1.5 shadow-lg">
                            <Link
                                v-for="item in navItems"
                                :key="item.href"
                                :href="item.href"
                                class="flex items-center gap-2 rounded-md px-2.5 py-1.5 text-[14px] font-bold"
                                :class="item.match($page.url) ? 'bg-kd-800 text-white' : 'text-k-700 hover:bg-k-100'"
                                @click="menuOpen = false"
                            >
                                <i class="inline-block size-1.5 rounded-full" :class="item.dot"></i>
                                {{ item.label }}
                            </Link>
                            <a href="/" target="_blank" class="flex items-center justify-between rounded-md px-2.5 py-1.5 text-[14px] font-medium text-k-500 hover:bg-k-100">
                                <span>معاينة المتجر</span>
                                <span>↗</span>
                            </a>
                        </nav>
                    </template>
                </div>

                <div class="ms-auto flex items-center gap-2">
                    <div class="relative">
                        <button
                            type="button"
                            @click="alertsOpen = !alertsOpen"
                            aria-label="التنبيهات"
                            title="التنبيهات"
                            class="relative inline-flex size-8 items-center justify-center rounded-md border border-k-200 bg-k-50 text-k-700 hover:bg-k-100"
                        >
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
                                <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
                            </svg>
                            <span
                                v-if="liveAlerts.length > 0"
                                class="absolute -end-1 -top-1 min-w-4 rounded-full bg-m-500 px-1 text-center text-[11px] font-bold leading-4 text-white"
                            >
                                {{ liveAlerts.length }}
                            </span>
                        </button>

                        <div v-if="alertsOpen" class="fixed inset-0 z-30" @click="alertsOpen = false"></div>
                        <div
                            v-if="alertsOpen"
                            class="absolute end-0 z-40 mt-1.5 w-72 max-w-[calc(100vw-1.5rem)] rounded-lg border border-k-200 bg-surface p-2 shadow-xl"
                        >
                            <div class="mb-1.5 flex items-center justify-between border-b border-k-100 pb-1.5">
                                <span class="text-[14px] font-bold">تنبيهات لحظية</span>
                                <button
                                    v-if="liveAlerts.length"
                                    type="button"
                                    @click="liveAlerts = []"
                                    class="text-[13px] text-k-400 hover:text-k-700"
                                >
                                    مسح
                                </button>
                            </div>
                            <div v-if="liveAlerts.length === 0" class="py-3 text-center text-[14px] text-k-400">
                                لا توجد تنبيهات جديدة
                            </div>
                            <ul v-else class="max-h-60 space-y-1.5 overflow-y-auto">
                                <li
                                    v-for="alert in liveAlerts"
                                    :key="alert.id"
                                    class="rounded-md border border-(color:--color-y-300) bg-y-50 p-2 text-[14px]"
                                >
                                    <div class="font-bold text-y-900">انخفاض مخزون: {{ alert.product_name }}</div>
                                    <div class="text-y-800">
                                        <code class="font-mono">{{ alert.sku }}</code> — متبقي {{ alert.available }} (الحد
                                        {{ alert.threshold }})
                                    </div>
                                    <div class="mt-0.5 text-[13px] text-y-700">{{ alert.time }}</div>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="hidden text-end leading-tight sm:block">
                        <div class="text-[14px] font-bold">{{ user?.name }}</div>
                        <div class="text-[13px] text-k-400">{{ user?.role }}</div>
                    </div>

                    <button
                        type="button"
                        @click="logout"
                        class="rounded-md bg-kd-800 px-2.5 py-1 text-[14px] font-bold text-white transition hover:bg-m-500"
                    >
                        خروج
                    </button>
                </div>
            </header>

            <div
                v-if="page.props.platformSupport"
                class="flex shrink-0 items-center gap-2 bg-m-600 px-3 py-1 text-[14px] font-bold text-white"
            >
                <span>جلسة دعم فني: أنت داخل كمالك المتجر من لوحة المنصة، وكل دخول مسجّل في سجل التدقيق.</span>
                <button type="button" class="ms-auto rounded bg-white/20 px-2 py-0.5 hover:bg-white/30" @click="logout">إنهاء الجلسة</button>
            </div>

            <div
                v-if="tenant?.billing?.customer_data_locked"
                class="flex shrink-0 items-center gap-2 bg-y-100 px-3 py-1.5 text-[14px] font-semibold text-y-900"
            >
                <span>{{ tenant.billing.lock_reason }}</span>
                <Link href="/dashboard/billing" class="ms-auto shrink-0 rounded bg-y-500 px-2 py-0.5 font-bold text-kd-900 hover:bg-y-400">
                    الباقة والفوترة
                </Link>
            </div>

            <main class="min-h-0 flex-1 overflow-y-auto p-3">
                <div class="flex min-h-full flex-col gap-3">
                    <div
                        v-if="flash?.success"
                        class="rounded-md border border-c-200 bg-c-50 px-3 py-1.5 text-xs font-semibold text-c-800"
                    >
                        {{ flash.success }}
                    </div>
                    <div
                        v-if="flash?.error"
                        class="rounded-md border border-m-200 bg-m-50 px-3 py-1.5 text-xs font-semibold text-m-800"
                    >
                        {{ flash.error }}
                    </div>

                    <slot />
                </div>
            </main>
        </div>
    </div>
</template>
