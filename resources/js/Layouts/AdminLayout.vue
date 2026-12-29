<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import type { AppPageProps } from '@/types';

const page = usePage<AppPageProps>();
const user = computed(() => page.props.auth.user);
const flash = computed(() => page.props.flash);

const navItems = [
    { label: 'نظرة عامة', href: '/admin', dot: 'bg-c-500', match: (url: string) => url === '/admin' || url.startsWith('/admin?') },
    { label: 'المتاجر', href: '/admin/tenants', dot: 'bg-c-500', match: (url: string) => url.startsWith('/admin/tenants') },
    { label: 'الباقات', href: '/admin/plans', dot: 'bg-y-500', match: (url: string) => url.startsWith('/admin/plans') },
    { label: 'الفواتير', href: '/admin/invoices', dot: 'bg-m-500', match: (url: string) => url.startsWith('/admin/invoices') },
    { label: 'سجل التدقيق', href: '/admin/audit', dot: 'bg-k-400', match: (url: string) => url.startsWith('/admin/audit') },
];

const menuOpen = ref(false);
const currentItem = computed(() => navItems.find((i) => i.match(page.url)) ?? navItems[0]);

function logout() {
    router.post('/admin/logout');
}
</script>

<template>
    <div class="dash-scale flex h-screen overflow-hidden bg-k-100 text-k-800">
        <aside class="k-fixed hidden w-44 shrink-0 flex-col bg-kd-900 text-k-100 lg:flex">
            <div class="flex h-1">
                <span class="flex-1 bg-c-500"></span>
                <span class="flex-1 bg-m-500"></span>
                <span class="flex-1 bg-y-500"></span>
                <span class="flex-1 bg-k-400"></span>
            </div>

            <div class="border-b border-white/10 px-3 py-3">
                <div class="flex items-center gap-2">
                    <img src="/images/logo.jpg" alt="UrcaShop" class="h-8 w-8 rounded-lg object-cover" />
                    <div class="text-sm font-extrabold text-white">UrcaShop</div>
                </div>
                <div class="mt-1.5 inline-block rounded bg-m-500 px-1.5 py-px text-[13px] font-bold text-white">لوحة المنصة</div>
            </div>

            <nav class="flex-1 space-y-0.5 p-2">
                <Link
                    v-for="item in navItems"
                    :key="item.href"
                    :href="item.href"
                    class="flex items-center gap-2 rounded-md border-s-2 px-2.5 py-1.5 text-xs font-semibold transition"
                    :class="item.match($page.url) ? 'border-c-500 bg-white/10 text-white' : 'border-transparent text-k-300 hover:bg-white/5 hover:text-white'"
                >
                    <i class="inline-block size-1.5 rounded-full" :class="item.dot"></i>
                    <span class="truncate">{{ item.label }}</span>
                </Link>

                <a href="/" target="_blank" class="mt-3 flex items-center justify-between rounded-md px-2.5 py-1.5 text-xs font-medium text-k-400 transition hover:bg-white/5 hover:text-white">
                    <span>الموقع العام</span>
                    <span>↗</span>
                </a>
            </nav>

            <div class="border-t border-white/10 px-3 py-2 text-[13px] text-k-400">super_admin · Central DB</div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="relative z-20 flex h-12 shrink-0 items-center gap-2 border-b border-k-200 bg-surface px-3">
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
                        <nav class="absolute start-0 top-full z-40 mt-1 w-48 space-y-0.5 rounded-lg border border-k-200 bg-surface p-1.5 shadow-lg">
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
                                <span>الموقع العام</span>
                                <span>↗</span>
                            </a>
                        </nav>
                    </template>
                </div>

                <div class="ms-auto flex items-center gap-2">
                    <ThemeToggle />
                    <div class="hidden text-end leading-tight sm:block">
                        <div class="text-[14px] font-bold">{{ user?.name }}</div>
                        <div class="text-[13px] text-k-400" dir="ltr">{{ user?.email }}</div>
                    </div>
                    <button type="button" class="rounded-md bg-kd-800 px-2.5 py-1 text-[14px] font-bold text-white transition hover:bg-m-500" @click="logout">خروج</button>
                </div>
            </header>

            <main class="min-h-0 flex-1 overflow-y-auto p-3">
                <div class="flex min-h-full flex-col gap-3">
                    <div v-if="flash?.success" class="rounded-md border border-c-200 bg-c-50 px-3 py-1.5 text-xs font-semibold text-c-800">{{ flash.success }}</div>
                    <div v-if="flash?.error" class="rounded-md border border-m-200 bg-m-50 px-3 py-1.5 text-xs font-semibold text-m-800">{{ flash.error }}</div>
                    <slot />
                </div>
            </main>
        </div>
    </div>
</template>
