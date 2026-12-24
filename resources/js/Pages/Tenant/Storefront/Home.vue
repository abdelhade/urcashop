<script setup lang="ts">
import { Head, InfiniteScroll, router } from '@inertiajs/vue3';
import LoadingMore from '@/Components/LoadingMore.vue';
import { computed } from 'vue';
import HomeCarousel from '@/Components/storefront/HomeCarousel.vue';
import ProductCard, { type CardProduct } from '@/Components/storefront/ProductCard.vue';
import ProductSection from '@/Components/storefront/ProductSection.vue';
import { heroBackground, type StorefrontConfig } from '@/composables/useStorefrontTheme';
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

const heroBg = computed(() =>
    heroBackground(home.value.hero, props.storeSettings.primary_color, props.storeSettings.storefront.colors.accent, props.storeSettings.banner_url),
);

const showGrid = computed(() => filtered.value || home.value.all_products.enabled || props.sections.length === 0);

const badges: Record<string, string> = {
    best_sellers: 'الأكثر مبيعًا',
    most_visited: 'رائج',
    new_arrivals: 'جديد',
};

function selectCategory(event: Event) {
    const slug = (event.target as HTMLSelectElement).value;
    const params: Record<string, string> = {};
    if (slug) params.category = slug;
    if (props.filters.q) params.q = props.filters.q;
    router.get('/', params);
}
</script>

<template>
    <Head :title="storeSettings.store_name" />

    <StorefrontLayout :store-settings="storeSettings" :initial-search="filters.q">
        <HomeCarousel v-if="home.carousel.enabled && !filtered" :carousel="home.carousel" />

        <section
            v-if="home.hero.enabled"
            class="sf-hero sf-reveal mb-8 rounded-3xl p-8 sm:p-10"
            :class="heroBg.classes"
            :style="heroBg.style"
        >
            <h1 class="text-2xl font-extrabold sm:text-4xl">{{ hero.title }}</h1>
            <p class="mt-2 max-w-2xl text-sm opacity-85 sm:text-base">{{ hero.subtitle }}</p>
        </section>

        <div v-if="home.categories.enabled && categories.length > 0" class="mb-6">
            <label for="sf-category" class="mb-1.5 block text-xs font-bold text-k-600">التصنيف</label>
            <select
                id="sf-category"
                class="w-full max-w-sm rounded-xl border border-k-300 bg-surface px-4 py-2.5 text-sm font-bold text-k-800 focus:border-c-500 focus:outline-none"
                :value="filters.category"
                @change="selectCategory"
            >
                <option value="">الكل</option>
                <option v-for="cat in categories" :key="cat.id" :value="cat.slug">{{ cat.name }} ({{ cat.products_count }})</option>
            </select>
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

            <InfiniteScroll v-else data="products" preserve-url :buffer="600">
                <div class="sf-grid grid gap-4 sm:gap-6">
                    <ProductCard v-for="product in products.data" :key="product.id" :product="product" :currency="storeSettings.currency" />
                </div>
                <template #loading>
                    <LoadingMore class="mt-4" />
                </template>
            </InfiniteScroll>
        </template>
    </StorefrontLayout>
</template>
