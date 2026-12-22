<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import HomeCarousel from '@/Components/storefront/HomeCarousel.vue';
import ProductCard, { type CardProduct } from '@/Components/storefront/ProductCard.vue';
import ProductSection from '@/Components/storefront/ProductSection.vue';
import { heroImageStyle, type StorefrontConfig } from '@/composables/useStorefrontTheme';
import StorefrontLayout from '@/Layouts/StorefrontLayout.vue';

const props = defineProps<{
    storeSettings: {
        store_name: string;
        tagline: string | null;
        primary_color: string;
        contact_phone: string | null;
        contact_email: string | null;
        currency: string;
        logo_url: string | null;
        banner_url: string | null;
        storefront: StorefrontConfig;
    };
    categories: {
        id: number;
        name: string;
        slug: string;
        products_count: number;
    }[];
    products: {
        data: CardProduct[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    sections: { key: string; title: string; products: CardProduct[] }[];
    filters: {
        category: string;
        q: string;
    };
}>();

const home = computed(() => props.storeSettings.storefront.home);
const filtered = computed(() => !!props.filters.category || !!props.filters.q);

const hero = computed(() => ({
    title: home.value.hero.title || props.storeSettings.store_name,
    subtitle: home.value.hero.subtitle || props.storeSettings.tagline || 'تصفح أحدث المنتجات المتوفرة لدينا مع تحديث لحظي للمخزون والأسعار.',
}));

const showGrid = computed(() => filtered.value || home.value.all_products.enabled || props.sections.length === 0);

const badges: Record<string, string> = {
    best_sellers: 'الأكثر مبيعًا',
    most_visited: 'رائج',
    new_arrivals: 'جديد',
};
</script>

<template>
    <Head :title="storeSettings.store_name" />

    <StorefrontLayout :store-settings="storeSettings" :initial-search="filters.q">
        <HomeCarousel v-if="home.carousel.enabled && !filtered" :carousel="home.carousel" />

        <section
            v-if="home.hero.enabled"
            class="sf-hero sf-reveal mb-8 rounded-3xl p-8 sm:p-10"
            :class="storeSettings.banner_url ? ['sf-hero-image', home.hero.overlay ? '' : 'sf-hero-clear'] : []"
            :style="heroImageStyle(storeSettings.banner_url)"
        >
            <h1 class="text-2xl font-extrabold sm:text-4xl">{{ hero.title }}</h1>
            <p class="mt-2 max-w-2xl text-sm opacity-85 sm:text-base">{{ hero.subtitle }}</p>
        </section>

        <div v-if="home.categories.enabled && categories.length > 0" class="mb-8 flex flex-wrap items-center gap-2">
            <Link
                href="/"
                class="rounded-full px-4 py-2 text-xs font-bold transition"
                :class="!filters.category ? 'bg-kd-900 text-white' : 'border border-k-200 bg-surface text-k-700 hover:bg-k-100'"
            >
                الكل
            </Link>
            <Link
                v-for="cat in categories"
                :key="cat.id"
                :href="`/?category=${cat.slug}`"
                class="rounded-full px-4 py-2 text-xs font-bold transition"
                :class="filters.category === cat.slug ? 'bg-kd-900 text-white' : 'border border-k-200 bg-surface text-k-700 hover:bg-k-100'"
            >
                {{ cat.name }} ({{ cat.products_count }})
            </Link>
        </div>

        <div v-if="!filtered && sections.length" class="mb-10 space-y-10">
            <ProductSection
                v-for="section in sections"
                :key="section.key"
                :title="section.title"
                :products="section.products"
                :currency="storeSettings.currency"
                :badge="badges[section.key]"
            />
        </div>

        <template v-if="showGrid">
            <h2 v-if="!filtered && sections.length" class="sf-section-title sf-reveal mb-4 text-lg font-extrabold text-k-900">كل المنتجات</h2>

            <div v-if="products.data.length === 0" class="rounded-3xl border border-k-200 bg-surface p-14 text-center">
                <p class="text-base font-bold text-k-700">لا توجد منتجات متاحة حاليًا في هذا القسم</p>
                <p class="mt-1 text-xs text-k-400">تفقد المتجر لاحقًا أو جرب البحث بكلمة أخرى</p>
            </div>

            <div v-else class="sf-grid grid gap-4 sm:gap-6">
                <ProductCard v-for="product in products.data" :key="product.id" :product="product" :currency="storeSettings.currency" />
            </div>

            <nav v-if="products.links.length > 3" class="mt-8 flex flex-wrap items-center justify-center gap-1" dir="ltr">
                <template v-for="(l, i) in products.links" :key="i">
                    <Link
                        v-if="l.url"
                        :href="l.url"
                        :class="['min-w-8 rounded-lg px-3 py-1.5 text-center text-xs font-bold', l.active ? 'sf-btn' : 'border border-k-200 bg-surface text-k-700 hover:bg-k-100']"
                        v-html="l.label"
                    />
                    <span v-else class="min-w-8 px-3 py-1.5 text-center text-xs text-k-300" v-html="l.label" />
                </template>
            </nav>
        </template>
    </StorefrontLayout>
</template>
