<script setup lang="ts">
import { computed, watch } from 'vue';
import { heroImageStyle, loadFont, type StorefrontConfig, storefrontRootClass, storefrontVars } from '@/composables/useStorefrontTheme';
import ProductCard, { type CardProduct } from './ProductCard.vue';

const props = defineProps<{
    config: StorefrontConfig;
    primary: string;
    storeName: string;
    dark: boolean;
    logoUrl?: string | null;
    bannerUrl?: string | null;
    /** Show only a compact sample (theme chooser tiles). */
    compact?: boolean;
}>();

const rootClass = computed(() => storefrontRootClass(props.config, props.dark));
const rootStyle = computed(() => storefrontVars(props.primary, props.config, props.dark));

watch(() => props.config.design.font, (font) => loadFont(font), { immediate: true });

const sample: CardProduct[] = [
    { id: 1, name: 'قميص قطن كلاسيك', slug: 'a', track_inventory: true, category: { id: 1, name: 'ملابس', slug: 'c' }, variants: [{ price: '650', compare_at_price: '800', stock: 5 }] },
    { id: 2, name: 'سماعة لاسلكية', slug: 'b', track_inventory: true, category: { id: 2, name: 'إلكترونيات', slug: 'd' }, variants: [{ price: '1850', compare_at_price: null, stock: 5 }] },
];

const hero = computed(() => props.config.home.hero);
const header = computed(() => props.config.header);
const announcement = computed(() => props.config.home.announcement?.trim());
const headerClass = computed(() =>
    header.value.style === 'primary' ? 'sf-header-primary' : header.value.style === 'transparent' ? 'sf-header-clear' : 'bg-surface',
);
</script>

<template>
    <div class="flex flex-col overflow-hidden rounded-xl bg-k-50 text-k-900" :class="rootClass" :style="rootStyle">
        <template v-if="compact">
            <div class="grid grid-cols-2 items-end gap-2 p-3">
                <ProductCard :product="sample[0]!" currency="ج.م" preview />
                <div class="space-y-2 pb-1">
                    <div class="sf-btn rounded-xl px-3 py-2 text-center text-xs font-bold">إضافة للسلة</div>
                    <div class="rounded-xl border border-k-200 bg-surface px-3 py-2 text-center text-xs font-bold text-k-700">ثانوي</div>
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
                <div
                    v-if="hero.enabled"
                    class="sf-hero rounded-2xl p-4"
                    :class="bannerUrl ? ['sf-hero-image', hero.overlay ? '' : 'sf-hero-clear'] : []"
                    :style="heroImageStyle(bannerUrl)"
                >
                    <div class="text-base font-extrabold">{{ hero.title || storeName }}</div>
                    <p class="mt-0.5 text-[13px] opacity-85">{{ hero.subtitle || 'تصفح أحدث المنتجات' }}</p>
                </div>

                <div v-if="config.home.categories.enabled" class="flex flex-wrap gap-1.5">
                    <span class="rounded-full bg-kd-900 px-2.5 py-1 text-[13px] font-bold text-white">الكل</span>
                    <span class="rounded-full border border-k-200 bg-surface px-2.5 py-1 text-[13px] font-bold text-k-700">ملابس</span>
                    <span class="rounded-full border border-k-200 bg-surface px-2.5 py-1 text-[13px] font-bold text-k-700">إلكترونيات</span>
                </div>

                <h3 class="sf-section-title text-sm font-extrabold">الأكثر مبيعًا</h3>
                <div class="grid grid-cols-2 gap-2">
                    <ProductCard :product="sample[0]!" currency="ج.م" badge="جديد" preview />
                    <ProductCard :product="sample[1]!" currency="ج.م" badge="جديد" preview />
                </div>

                <div class="sf-btn rounded-xl py-2 text-center text-xs font-extrabold">إضافة إلى السلة</div>
            </div>
        </template>
    </div>
</template>
