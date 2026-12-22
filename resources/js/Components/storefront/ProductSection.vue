<script setup lang="ts">
import ProductCard, { type CardProduct } from './ProductCard.vue';

defineProps<{
    title: string;
    products: CardProduct[];
    currency: string;
    badge?: string;
}>();
</script>

<template>
    <section class="space-y-4">
        <h2 class="sf-section-title sf-reveal text-lg font-extrabold text-k-900">{{ title }}</h2>
        <div class="sf-grid grid gap-4 sm:gap-6">
            <ProductCard v-for="product in products" :key="product.id" :product="product" :currency="currency" :badge="badge" />
        </div>
    </section>
</template>
