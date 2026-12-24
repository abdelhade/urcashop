<script setup lang="ts">
import { computed, watch } from 'vue';
import { bannerArt, MOTIFS, PRODUCT_NAMES, productArt } from '@/composables/sampleArt';
import { heroBackground, heroImageStyle, loadFont, type StorefrontConfig, storefrontRootClass, storefrontVars } from '@/composables/useStorefrontTheme';
import HomeCarousel from './HomeCarousel.vue';
import ProductCard, { type CardProduct } from './ProductCard.vue';

const props = defineProps<{
    config: StorefrontConfig;
    primary: string;
    storeName: string;
    dark: boolean;
    logoUrl?: string | null;
    bannerUrl?: string | null;
    /**
     * Sample artwork set (see MOTIFS). When given, a sample banner is shown too;
     * without it only the product pictures are sample art and the banner is the store's own.
     */
    motif?: string;
    /** Show only a compact sample (theme / preset tiles). */
    compact?: boolean;
}>();

const rootClass = computed(() => [
    ...storefrontRootClass(props.config, props.dark),
    'sf-preview',
    ...(props.compact ? ['sf-compact'] : []),
]);
const carousel = computed(() => props.config.home.carousel);
const hasCarousel = computed(() => !props.motif && carousel.value.enabled && carousel.value.slides.some((s) => s.image_url));
const rootStyle = computed(() => storefrontVars(props.primary, props.config, props.dark));

watch(() => props.config.design.font, (font) => loadFont(font), { immediate: true });

const art = computed(() => MOTIFS[props.motif ?? 'classic'] ?? MOTIFS.classic!);
const accent = computed(() => props.config.colors.accent || '#e6007e');

const sample = computed<CardProduct[]>(() =>
    art.value.products.map((kind, index) => ({
        id: index + 1,
        name: PRODUCT_NAMES[kind],
        slug: kind,
        track_inventory: true,
        category: { id: index + 1, name: index ? 'الأكثر مبيعًا' : 'جديد', slug: kind },
        variants: [{ price: index ? '1850' : '650', compare_at_price: index ? null : '800', stock: 5 }],
        primary_image: { url: productArt(kind, props.primary, accent.value, props.dark) },
    })),
);

const banner = computed(() => props.bannerUrl ?? (props.motif ? bannerArt(art.value.banner, props.primary, accent.value) : null));

const hero = computed(() => props.config.home.hero);
/** Sample artwork (preset tiles) always shows its banner; the store's own preview follows the chosen hero background. */
const heroBg = computed(() =>
    props.motif && banner.value
        ? { classes: ['sf-hero-image', hero.value.overlay ? '' : 'sf-hero-clear'], style: heroImageStyle(banner.value) }
        : heroBackground(hero.value, props.primary, accent.value, props.bannerUrl),
);
const header = computed(() => props.config.header);
const announcement = computed(() => props.config.home.announcement?.trim());
const headerClass = computed(() =>
    header.value.style === 'primary' ? 'sf-header-primary' : header.value.style === 'transparent' ? 'sf-header-clear' : 'bg-surface',
);
</script>

<template>
    <div class="flex flex-col overflow-hidden rounded-xl bg-k-50 text-k-900" :class="rootClass" :style="rootStyle">
        <template v-if="compact">
            <div class="space-y-2.5 p-3">
                <div
                    class="sf-hero rounded-xl px-3 py-3"
                    :class="motif && banner ? 'sf-hero-image' : ''"
                    :style="motif && banner ? heroImageStyle(banner) : undefined"
                >
                    <div class="truncate text-xs font-extrabold">{{ storeName }}</div>
                    <p class="truncate text-[12px] opacity-85">تسوّق أحدث المنتجات</p>
                </div>
                <div class="grid grid-cols-2 items-end gap-2">
                    <ProductCard :product="sample[0]!" currency="ج.م" preview compact />
                    <div class="space-y-1.5 pb-0.5">
                        <div class="sf-btn rounded-xl px-2.5 py-1.5 text-center text-[12px] font-bold">إضافة للسلة</div>
                        <div class="rounded-xl border border-k-200 bg-surface px-2.5 py-1.5 text-center text-[12px] font-bold text-k-700">ثانوي</div>
                    </div>
                </div>
            </div>
        </template>

        <template v-else>
            <div v-if="announcement" class="sf-announcement px-3 py-1 text-center text-[13px] font-bold">{{ announcement }}</div>

            <div class="flex items-center justify-between gap-2 border-b border-k-200 px-3 py-2" :class="headerClass">
                <div class="flex items-center gap-2">
                    <img v-if="logoUrl" :src="logoUrl" :alt="storeName" class="h-7 w-auto max-w-24 object-contain" />
                    <span v-else class="sf-btn flex size-7 items-center justify-center rounded-lg text-sm font-extrabold">{{ storeName.charAt(0) || 'م' }}</span>
                    <span v-if="header.show_name" class="text-sm font-extrabold text-k-900">{{ storeName }}</span>
                </div>
                <span v-if="header.show_search" class="hidden h-6 flex-1 rounded-md border border-k-200 bg-k-50 sm:block"></span>
                <span class="sf-btn rounded-lg px-2.5 py-1 text-[13px] font-bold">السلة</span>
            </div>

            <div class="space-y-3 p-3">
                <HomeCarousel v-if="hasCarousel" :carousel="carousel" preview />
                <div
                    v-if="hero.enabled"
                    class="sf-hero rounded-2xl p-4"
                    :class="heroBg.classes"
                    :style="heroBg.style"
                >
                    <div class="text-base font-extrabold">{{ hero.title || storeName }}</div>
                    <p class="mt-0.5 text-[13px] opacity-85">{{ hero.subtitle || 'تصفح أحدث المنتجات' }}</p>
                </div>

                <div v-if="config.home.categories.enabled" class="max-w-40 rounded-lg border border-k-300 bg-surface px-2.5 py-1.5 text-[13px] font-bold text-k-800">
                    الكل ▾
                </div>

                <h3 class="sf-section-title text-sm font-extrabold">الأكثر مبيعًا</h3>
                <div class="grid grid-cols-2 gap-2">
                    <ProductCard :product="sample[0]!" currency="ج.م" badge="جديد" preview />
                    <ProductCard :product="sample[1]!" currency="ج.م" badge="جديد" preview />
                </div>

                <div class="sf-btn rounded-xl py-2 text-center text-xs font-extrabold">إضافة إلى السلة</div>
            </div>

            <div class="sf-footer border-t border-k-200 bg-surface px-3 py-2 text-[13px] text-k-500">{{ config.footer.text || `© ${storeName}` }}</div>
        </template>
    </div>
</template>
