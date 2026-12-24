<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

export interface CardProduct {
    id: number;
    name: string;
    slug: string;
    track_inventory: boolean;
    category?: { id: number; name: string; slug: string } | null;
    variants: { price: string; compare_at_price: string | null; stock: number }[];
    primary_image?: { url: string } | null;
}

const props = defineProps<{
    product: CardProduct;
    currency: string;
    /** Highlight label shown on the image, e.g. "جديد". */
    badge?: string;
    /** Non-navigating card used by the dashboard preview. */
    preview?: boolean;
    /** Tighter spacing for small theme / preset preview tiles. */
    compact?: boolean;
}>();

const first = computed(() => props.product.variants[0]);
const soldOut = computed(() => props.product.track_inventory && props.product.variants.reduce((sum, v) => sum + v.stock, 0) === 0);

const discount = computed(() => {
    const price = Number(first.value?.price);
    const was = Number(first.value?.compare_at_price);

    return was > price && price > 0 ? Math.round((1 - price / was) * 100) : 0;
});
</script>

<template>
    <component
        :is="preview ? 'div' : Link"
        v-bind="preview ? {} : { href: `/products/${product.slug}` }"
        class="sf-card sf-reveal shadow-card group flex flex-col overflow-hidden rounded-2xl border border-k-200 bg-surface"
    >
        <div class="sf-card-img relative aspect-square overflow-hidden bg-k-100">
            <img v-if="product.primary_image" :src="product.primary_image.url" :alt="product.name" class="h-full w-full object-contain" />
            <div v-else class="flex h-full w-full items-center justify-center px-3 text-center text-sm font-semibold text-k-400">
                {{ product.name }}
            </div>

            <span v-if="soldOut" class="absolute rounded-full bg-m-600 font-bold text-white" :class="compact ? 'end-1.5 top-1.5 px-1.5 py-0.5 text-[10px]' : 'end-3 top-3 px-2.5 py-1 text-[13px]'">نفد المخزون</span>
            <span v-else-if="discount" class="sf-badge absolute rounded-full font-bold" :class="compact ? 'end-1.5 top-1.5 px-1.5 py-0.5 text-[10px]' : 'end-3 top-3 px-2.5 py-1 text-[13px]'">-{{ discount }}%</span>
            <span v-else-if="badge" class="sf-badge absolute rounded-full font-bold" :class="compact ? 'end-1.5 top-1.5 px-1.5 py-0.5 text-[10px]' : 'end-3 top-3 px-2.5 py-1 text-[13px]'">{{ badge }}</span>
        </div>

        <div class="flex flex-1 flex-col justify-between" :class="compact ? 'space-y-1 p-2' : 'space-y-2 p-4'">
            <div>
                <div v-if="product.category" class="sf-card-cat font-semibold text-k-400" :class="compact ? 'text-[10px]' : 'text-[13px]'">{{ product.category.name }}</div>
                <h3 class="line-clamp-2 font-extrabold text-k-900 transition group-hover:text-c-600" :class="compact ? 'text-[11px] leading-snug' : 'text-sm'">{{ product.name }}</h3>
            </div>

            <div class="flex flex-wrap items-baseline gap-1.5 pt-0.5">
                <span class="font-extrabold text-k-900" :class="compact ? 'text-xs' : 'text-base'">{{ first?.price }} {{ currency }}</span>
                <span v-if="first?.compare_at_price" class="sf-card-compare text-k-400 line-through" :class="compact ? 'text-[10px]' : 'text-xs'">{{ first.compare_at_price }}</span>
            </div>
        </div>
    </component>
</template>
