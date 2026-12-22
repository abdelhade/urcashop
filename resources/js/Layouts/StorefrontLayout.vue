<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import { pinStorefrontMode, releaseStorefrontMode, useTheme } from '@/composables/useTheme';
import { DEFAULT_PRIMARY, loadFont, type StorefrontConfig, storefrontRootClass, storefrontVars } from '@/composables/useStorefrontTheme';
import type { AppPageProps } from '@/types';

const props = defineProps<{
    storeSettings?: {
        store_name: string;
        tagline?: string | null;
        primary_color?: string;
        contact_phone?: string | null;
        contact_email?: string | null;
        currency?: string;
        logo_url?: string | null;
        storefront?: StorefrontConfig;
    };
    initialSearch?: string;
}>();

const page = usePage<AppPageProps>();
const user = computed(() => page.props.auth.user);
const tenant = computed(() => page.props.tenant);
const cartCount = computed(() => page.props.cartCount ?? 0);
const flash = computed(() => page.props.flash);
const searchQuery = ref(props.initialSearch ?? '');

const config = computed(() => props.storeSettings?.storefront);
const primary = computed(() => props.storeSettings?.primary_color || DEFAULT_PRIMARY);
const colorMode = computed(() => config.value?.color_mode ?? 'both');
const announcement = computed(() => config.value?.home.announcement?.trim() ?? '');

const { isDark } = useTheme();

watch(colorMode, (mode) => pinStorefrontMode(mode), { immediate: true });
onBeforeUnmount(releaseStorefrontMode);

watch(() => config.value?.design.font, (font) => font && loadFont(font), { immediate: true });

const rootClass = computed(() => (config.value ? storefrontRootClass(config.value) : ['sf-root', 'sf-theme-radius', 'font-sans']));
const rootStyle = computed(() => (config.value ? storefrontVars(primary.value, config.value, isDark.value) : {}));

const header = computed(() => config.value?.header ?? { sticky: true, style: 'surface', show_name: true, show_tagline: true, show_search: true });
const headerClass = computed(() => [
    header.value.sticky ? 'sticky top-0 z-20' : 'relative z-20',
    header.value.style === 'primary' ? 'sf-header-primary' : header.value.style === 'transparent' ? 'sf-header-clear' : 'bg-surface',
]);
const storeName = computed(() => props.storeSettings?.store_name || tenant.value?.name || '');

function submitSearch() {
    router.get('/', { q: searchQuery.value || undefined }, { preserveState: true });
}
</script>

<template>
    <div class="flex min-h-screen flex-col bg-k-50 text-k-900" :class="rootClass" :style="rootStyle">
        <div v-if="announcement" class="sf-announcement px-4 py-1.5 text-center text-xs font-bold">{{ announcement }}</div>

        <header class="border-b border-k-200" :class="headerClass">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 py-4 flex flex-wrap items-center justify-between gap-4">
                <Link href="/" class="flex items-center gap-3">
                    <img v-if="storeSettings?.logo_url" :src="storeSettings.logo_url" :alt="storeName" class="h-10 w-auto max-w-40 object-contain" />
                    <div
                        v-else
                        class="sf-btn w-10 h-10 rounded-xl flex items-center justify-center font-extrabold text-lg shadow-sm"
                    >
                        {{ (storeName || 'U').charAt(0) }}
                    </div>
                    <div v-if="header.show_name || (header.show_tagline && storeSettings?.tagline)">
                        <div v-if="header.show_name" class="text-lg font-extrabold text-k-900">
                            {{ storeName }}
                        </div>
                        <div v-if="header.show_tagline && storeSettings?.tagline" class="text-xs text-k-500">
                            {{ storeSettings.tagline }}
                        </div>
                    </div>
                </Link>

                <form v-if="header.show_search" @submit.prevent="submitSearch" class="flex-1 max-w-md">
                    <div class="relative">
                        <input
                            v-model="searchQuery"
                            type="search"
                            placeholder="ابحث عن منتج..."
                            class="w-full rounded-xl border border-k-300 bg-k-50 px-4 py-2 text-sm focus:bg-surface focus:border-c-500 focus:outline-none"
                        />
                    </div>
                </form>

                <div class="flex items-center gap-2 text-sm">
                    <ThemeToggle v-if="colorMode === 'both'" />
                    <Link
                        v-if="user && ['owner', 'admin', 'staff'].includes(user.role || '')"
                        href="/dashboard"
                        class="px-3.5 py-2 rounded-xl bg-kd-900 text-white font-semibold text-xs hover:bg-kd-800 transition"
                    >
                        لوحة التحكم
                    </Link>
                    <template v-else-if="!user">
                        <Link href="/login" class="px-3 py-2 rounded-xl text-k-700 font-semibold text-xs hover:bg-k-100 transition">دخول</Link>
                        <Link href="/register" class="px-3 py-2 rounded-xl border border-k-200 hover:bg-k-100 text-k-700 font-semibold text-xs transition">حساب جديد</Link>
                    </template>
                    <template v-else>
                        <span class="hidden text-xs font-semibold text-k-600 sm:inline">{{ user.name }}</span>
                        <button type="button" class="px-3 py-2 rounded-xl text-xs font-semibold text-k-600 hover:bg-k-100" @click="router.post('/logout')">خروج</button>
                    </template>

                    <Link
                        href="/cart"
                        class="sf-btn relative flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-xs font-bold shadow-sm"
                    >
                        السلة
                        <span class="flex min-w-5 items-center justify-center rounded-full bg-surface px-1.5 text-[13px] font-extrabold text-k-900">
                            {{ cartCount }}
                        </span>
                    </Link>
                </div>
            </div>
        </header>

        <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 py-8">
            <div v-if="flash?.success" class="mb-4 rounded-xl border border-c-200 bg-c-50 px-4 py-2.5 text-xs font-bold text-c-800">{{ flash.success }}</div>
            <div v-if="flash?.error" class="mb-4 rounded-xl border border-m-200 bg-m-50 px-4 py-2.5 text-xs font-bold text-m-800">{{ flash.error }}</div>
            <slot />
        </main>

        <footer class="bg-surface border-t border-k-200 py-6 mt-12">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 flex flex-wrap items-center justify-between gap-4 text-xs text-k-500">
                <div>© {{ new Date().getFullYear() }} {{ storeSettings?.store_name || tenant?.name }} — يعمل عبر UrcaShop</div>
                <div class="flex items-center gap-4">
                    <span v-if="storeSettings?.contact_phone">{{ storeSettings.contact_phone }}</span>
                    <span v-if="storeSettings?.contact_email">{{ storeSettings.contact_email }}</span>
                    <span class="font-semibold text-k-700">العملة: {{ storeSettings?.currency || tenant?.currency || 'EGP' }}</span>
                </div>
            </div>
        </footer>
    </div>
</template>
