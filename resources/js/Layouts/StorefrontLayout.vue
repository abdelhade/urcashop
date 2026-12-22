<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import { pinStorefrontMode, releaseStorefrontMode, useTheme } from '@/composables/useTheme';
import { DEFAULT_PRIMARY, FX_DEFAULTS, loadFont, type StorefrontConfig, storefrontRootClass, storefrontVars } from '@/composables/useStorefrontTheme';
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

const footer = computed(() => ({ ...FX_DEFAULTS.footer, text: '', ...config.value?.footer }));
const whatsapp = computed(() => config.value?.extras?.whatsapp);
const whatsappUrl = computed(() => {
    const wa = whatsapp.value;
    if (!wa?.enabled || !wa.number) return null;

    return `https://wa.me/${wa.number}${wa.message ? `?text=${encodeURIComponent(wa.message)}` : ''}`;
});

function submitSearch() {
    router.get('/', { q: searchQuery.value || undefined }, { preserveState: true });
}

// Reveal-on-scroll: elements marked .sf-reveal get .sf-in once they enter the viewport.
const root = ref<HTMLElement | null>(null);
const showTop = ref(false);
let intersection: IntersectionObserver | null = null;
let mutation: MutationObserver | null = null;

function watchNewElements() {
    root.value?.querySelectorAll<HTMLElement>('.sf-reveal:not(.sf-in):not([data-sf-seen])').forEach((el) => {
        el.dataset.sfSeen = '1';
        intersection ? intersection.observe(el) : el.classList.add('sf-in');
    });
}

const onScroll = () => (showTop.value = window.scrollY > 500);
const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

onMounted(() => {
    if ('IntersectionObserver' in window) {
        intersection = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    if (!entry.isIntersecting) return;

                    entry.target.classList.add('sf-in');
                    intersection?.unobserve(entry.target);
                });
            },
            { threshold: 0.08, rootMargin: '0px 0px -4% 0px' },
        );
    }

    watchNewElements();

    if (root.value) {
        mutation = new MutationObserver(watchNewElements);
        mutation.observe(root.value, { childList: true, subtree: true });
    }

    window.addEventListener('scroll', onScroll, { passive: true });
});

onBeforeUnmount(() => {
    intersection?.disconnect();
    mutation?.disconnect();
    window.removeEventListener('scroll', onScroll);
});
</script>

<template>
    <div ref="root" class="flex min-h-screen flex-col bg-k-50 text-k-900" :class="rootClass" :style="rootStyle">
        <div v-if="announcement" class="sf-announcement px-4 py-1.5 text-center text-xs font-bold">{{ announcement }}</div>

        <header class="border-b border-k-200" :class="headerClass">
            <div class="sf-container mx-auto flex flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6">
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
                        data-sf-cart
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

        <main class="sf-container mx-auto w-full flex-1 px-4 py-8 sm:px-6">
            <div v-if="flash?.success" class="mb-4 rounded-xl border border-c-200 bg-c-50 px-4 py-2.5 text-xs font-bold text-c-800">{{ flash.success }}</div>
            <div v-if="flash?.error" class="mb-4 rounded-xl border border-m-200 bg-m-50 px-4 py-2.5 text-xs font-bold text-m-800">{{ flash.error }}</div>
            <slot />
        </main>

        <footer class="sf-footer mt-12 border-t border-k-200 bg-surface py-6">
            <div class="sf-container mx-auto flex flex-wrap items-center justify-between gap-4 px-4 text-xs text-k-500 sm:px-6">
                <div class="space-y-1">
                    <div v-if="footer.text" class="max-w-xl text-sm font-semibold text-k-700">{{ footer.text }}</div>
                    <div>© {{ new Date().getFullYear() }} {{ storeSettings?.store_name || tenant?.name }} — يعمل عبر UrcaShop</div>
                </div>
                <div class="flex items-center gap-4">
                    <template v-if="footer.show_contact">
                        <span v-if="storeSettings?.contact_phone">{{ storeSettings.contact_phone }}</span>
                        <span v-if="storeSettings?.contact_email">{{ storeSettings.contact_email }}</span>
                    </template>
                    <span class="font-semibold text-k-700">العملة: {{ storeSettings?.currency || tenant?.currency || 'EGP' }}</span>
                </div>
            </div>
        </footer>

        <a
            v-if="whatsappUrl"
            :href="whatsappUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="sf-fab right-5 bg-[#25d366] text-white"
            aria-label="تواصل عبر واتساب"
        >
            <svg viewBox="0 0 24 24" class="size-6" fill="currentColor" aria-hidden="true">
                <path d="M12.04 2a9.9 9.9 0 0 0-8.5 14.9L2 22l5.25-1.4A9.9 9.9 0 1 0 12.04 2Zm0 18.1a8.2 8.2 0 0 1-4.2-1.15l-.3-.18-3.1.83.83-3.03-.2-.31a8.2 8.2 0 1 1 6.97 3.84Zm4.5-6.14c-.25-.12-1.46-.72-1.69-.8-.23-.09-.39-.13-.56.12-.17.25-.64.8-.78.97-.14.16-.29.18-.54.06a6.7 6.7 0 0 1-3.3-2.88c-.25-.43.25-.4.72-1.33.08-.16.04-.3-.02-.42-.06-.12-.56-1.35-.77-1.85-.2-.48-.4-.42-.56-.43h-.48c-.17 0-.43.06-.66.31s-.87.85-.87 2.07.89 2.4 1.01 2.57c.12.16 1.75 2.67 4.24 3.75 1.58.68 2.2.74 3 .62.49-.07 1.46-.6 1.67-1.17.2-.58.2-1.07.14-1.17-.06-.1-.23-.16-.48-.28Z" />
            </svg>
        </a>

        <button
            v-if="config?.extras?.scroll_top && showTop"
            type="button"
            class="sf-fab left-5 bg-kd-900 text-white"
            aria-label="العودة للأعلى"
            @click="scrollToTop"
        >
            <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m6 15 6-6 6 6" /></svg>
        </button>
    </div>
</template>
