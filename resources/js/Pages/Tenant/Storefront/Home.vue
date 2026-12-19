<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import StorefrontLayout from '@/Layouts/StorefrontLayout.vue';

interface StorefrontProduct {
    id: number;
    name: string;
    slug: string;
    track_inventory: boolean;
    category?: { id: number; name: string; slug: string } | null;
    variants: {
        id: number;
        title: string;
        price: string;
        compare_at_price: string | null;
        stock: number;
    }[];
    primary_image?: { url: string } | null;
}

const props = defineProps<{
    storeSettings: {
        store_name: string;
        tagline: string | null;
        primary_color: string;
        contact_phone: string | null;
        contact_email: string | null;
        currency: string;
    };
    categories: {
        id: number;
        name: string;
        slug: string;
        products_count: number;
    }[];
    products: {
        data: StorefrontProduct[];
    };
    filters: {
        category: string;
        q: string;
    };
}>();

function totalStock(product: StorefrontProduct): number {
    return product.variants.reduce((sum, v) => sum + v.stock, 0);
}
</script>

<template>
    <Head :title="storeSettings.store_name" />

    <StorefrontLayout :store-settings="storeSettings" :initial-search="filters.q">
        <!-- Hero Banner -->
        <section
            class="rounded-3xl p-8 sm:p-10 text-white mb-8 shadow-lg"
            :style="{ background: `linear-gradient(135deg, ${storeSettings.primary_color || '#00aeef'}, #231f20)` }"
        >
            <h1 class="text-2xl sm:text-4xl font-extrabold">{{ storeSettings.store_name }}</h1>
            <p class="text-sm sm:text-base text-white/85 mt-2 max-w-2xl">
                {{ storeSettings.tagline || 'تصفح أحدث المنتجات المتوفرة لدينا مع تحديث لحظي للمخزون والأسعار.' }}
            </p>
        </section>

        <!-- Categories Pills -->
        <div v-if="categories.length > 0" class="flex flex-wrap items-center gap-2 mb-8">
            <Link
                href="/"
                class="px-4 py-2 rounded-full text-xs font-bold transition"
                :class="!filters.category ? 'bg-kd-900 text-white' : 'bg-surface border border-k-200 text-k-700 hover:bg-k-100'"
            >
                الكل
            </Link>
            <Link
                v-for="cat in categories"
                :key="cat.id"
                :href="`/?category=${cat.slug}`"
                class="px-4 py-2 rounded-full text-xs font-bold transition"
                :class="filters.category === cat.slug
                    ? 'bg-kd-900 text-white'
                    : 'bg-surface border border-k-200 text-k-700 hover:bg-k-100'"
            >
                {{ cat.name }} ({{ cat.products_count }})
            </Link>
        </div>

        <!-- Products Grid -->
        <div v-if="products.data.length === 0" class="bg-surface rounded-3xl border border-k-200 p-14 text-center">
            <p class="text-base font-bold text-k-700">لا توجد منتجات متاحة حاليًا في هذا القسم</p>
            <p class="text-xs text-k-400 mt-1">تفقد المتجر لاحقًا أو جرب البحث بكلمة أخرى</p>
        </div>

        <div v-else class="grid sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">
            <Link
                v-for="product in products.data"
                :key="product.id"
                :href="`/products/${product.slug}`"
                class="group bg-surface rounded-2xl border border-k-200 overflow-hidden hover:shadow-lg transition flex flex-col"
            >
                <div class="aspect-square bg-k-100 relative overflow-hidden">
                    <img
                        v-if="product.primary_image"
                        :src="product.primary_image.url"
                        :alt="product.name"
                        class="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                    />
                    <div
                        v-else
                        class="w-full h-full flex items-center justify-center text-k-400 text-sm font-semibold"
                    >
                        {{ product.name }}
                    </div>

                    <span
                        v-if="product.track_inventory && totalStock(product) === 0"
                        class="absolute top-3 right-3 px-2.5 py-1 rounded-full bg-m-600 text-white text-[13px] font-bold"
                    >
                        نفد المخزون
                    </span>
                </div>

                <div class="p-4 flex-1 flex flex-col justify-between space-y-2">
                    <div>
                        <div v-if="product.category" class="text-[13px] text-k-400 font-semibold">
                            {{ product.category.name }}
                        </div>
                        <h3 class="text-sm font-extrabold text-k-900 group-hover:text-c-600 transition line-clamp-2">
                            {{ product.name }}
                        </h3>
                    </div>

                    <div class="flex items-baseline gap-2 pt-1">
                        <span class="text-base font-extrabold text-k-900">
                            {{ product.variants[0]?.price }} {{ storeSettings.currency }}
                        </span>
                        <span
                            v-if="product.variants[0]?.compare_at_price"
                            class="text-xs text-k-400 line-through"
                        >
                            {{ product.variants[0]?.compare_at_price }}
                        </span>
                    </div>
                </div>
            </Link>
        </div>
    </StorefrontLayout>
</template>
