<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import StorefrontLayout from '@/Layouts/StorefrontLayout.vue';
import type { AppPageProps } from '@/types';

interface VariantDetail {
    id: number;
    title: string;
    sku: string;
    price: string;
    compare_at_price: string | null;
    stock: number;
    low_stock_threshold: number;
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
    product: {
        id: number;
        name: string;
        slug: string;
        description: string | null;
        track_inventory: boolean;
        category?: { id: number; name: string; slug: string } | null;
        variants: VariantDetail[];
        images: { id: number; url: string; alt_text: string | null }[];
    };
    relatedProducts: {
        id: number;
        name: string;
        slug: string;
        variants: { price: string }[];
        primary_image?: { url: string } | null;
    }[];
}>();

const page = usePage<AppPageProps>();
const tenantId = computed(() => page.props.tenant?.id);

// Reactive local copy so live Reverb events update stock & price instantaneously without page reload!
const liveVariants = reactive<VariantDetail[]>(
    props.product.variants.map((v) => ({ ...v })),
);

const selectedVariantId = ref<number>(liveVariants[0]?.id ?? 0);
const selectedImage = ref<string | null>(props.product.images[0]?.url ?? null);
const liveNotice = ref<string | null>(null);

const selectedVariant = computed(
    () => liveVariants.find((v) => v.id === selectedVariantId.value) ?? liveVariants[0],
);

const isAvailable = computed(() => {
    if (!props.product.track_inventory) return true;
    return (selectedVariant.value?.stock ?? 0) > 0;
});

const quantity = ref(1);
const adding = ref(false);
const added = ref(false);
const addError = ref<string | null>(null);

const maxQuantity = computed(() => (props.product.track_inventory ? Math.max(1, Math.min(selectedVariant.value?.stock ?? 1, 99)) : 99));

watch(selectedVariantId, () => {
    quantity.value = 1;
    added.value = false;
    addError.value = null;
});

function addToCart() {
    if (!selectedVariant.value) return;

    addError.value = null;
    router.post(
        '/cart/items',
        { variant_id: selectedVariant.value.id, quantity: Math.min(Math.max(1, quantity.value || 1), maxQuantity.value) },
        {
            preserveScroll: true,
            onStart: () => (adding.value = true),
            onFinish: () => (adding.value = false),
            onSuccess: () => (added.value = true),
            onError: (errors) => (addError.value = errors.quantity || errors.variant_id || 'تعذرت الإضافة إلى السلة.'),
        },
    );
}

let channelName: string | null = null;
let noticeTimer: ReturnType<typeof setTimeout> | null = null;

function flashLiveNotice(msg: string) {
    liveNotice.value = msg;
    if (noticeTimer) clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => {
        liveNotice.value = null;
    }, 5000);
}

onMounted(() => {
    if (!window.Echo || !tenantId.value) return;

    channelName = `tenant.${tenantId.value}.product.${props.product.id}`;
    window.Echo.channel(channelName)
        .listen('.stock.updated', (payload: { variant_id: number; available: number; in_stock: boolean }) => {
            const target = liveVariants.find((v) => v.id === payload.variant_id);
            if (target) {
                target.stock = payload.available;
                flashLiveNotice(
                    payload.available === 0
                        ? `نفد مخزون "${target.title}" للتو!`
                        : `تحديث لحظي للمخزون: متبقي ${payload.available} قطعة`,
                );
            }
        })
        .listen('.price.changed', (payload: { variant_id: number; old_price: string; new_price: string }) => {
            const target = liveVariants.find((v) => v.id === payload.variant_id);
            if (target) {
                target.price = payload.new_price;
                flashLiveNotice(`تم تحديث السعر لحظيًا إلى ${payload.new_price} ${props.storeSettings.currency}`);
            }
        });
});

onBeforeUnmount(() => {
    if (window.Echo && channelName) {
        window.Echo.leave(channelName);
    }
});
</script>

<template>
    <Head :title="`${product.name} — ${storeSettings.store_name}`" />

    <StorefrontLayout :store-settings="storeSettings">
        <div class="mb-4 text-xs text-k-500 flex items-center gap-2">
            <Link href="/" class="hover:text-k-900">الرئيسية</Link>
            <template v-if="product.category">
                <span>/</span>
                <Link :href="`/?category=${product.category.slug}`" class="hover:text-k-900">
                    {{ product.category.name }}
                </Link>
            </template>
            <span>/</span>
            <span class="text-k-900 font-semibold">{{ product.name }}</span>
        </div>

        <div
            v-if="liveNotice"
            class="mb-6 rounded-2xl bg-c-600 text-white px-4 py-3 text-xs font-bold shadow-md flex items-center justify-between transition"
        >
            <span>⚡ {{ liveNotice }}</span>
        </div>

        <div class="bg-surface rounded-3xl border border-k-200 p-6 sm:p-8 grid lg:grid-cols-12 gap-8">
            <!-- Gallery -->
            <div class="lg:col-span-6 space-y-3">
                <div class="aspect-square rounded-2xl bg-k-100 overflow-hidden border border-k-200">
                    <img
                        v-if="selectedImage"
                        :src="selectedImage"
                        :alt="product.name"
                        class="w-full h-full object-cover"
                    />
                    <div
                        v-else
                        class="w-full h-full flex items-center justify-center text-k-400 font-bold"
                    >
                        {{ product.name }}
                    </div>
                </div>

                <div v-if="product.images.length > 1" class="flex gap-2 overflow-x-auto">
                    <button
                        v-for="img in product.images"
                        :key="img.id"
                        type="button"
                        @click="selectedImage = img.url"
                        class="w-16 h-16 rounded-xl overflow-hidden border-2 flex-shrink-0"
                        :class="selectedImage === img.url ? 'border-c-600' : 'border-transparent'"
                    >
                        <img :src="img.url" :alt="img.alt_text || product.name" class="w-full h-full object-cover" />
                    </button>
                </div>
            </div>

            <!-- Details -->
            <div class="lg:col-span-6 space-y-5">
                <div>
                    <span
                        v-if="product.category"
                        class="inline-block text-xs font-bold text-c-600 mb-1"
                    >
                        {{ product.category.name }}
                    </span>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-k-900">{{ product.name }}</h1>
                </div>

                <!-- Price -->
                <div class="flex items-baseline gap-3">
                    <span class="text-3xl font-extrabold text-k-900">
                        {{ selectedVariant?.price }} {{ storeSettings.currency }}
                    </span>
                    <span
                        v-if="selectedVariant?.compare_at_price"
                        class="text-base text-k-400 line-through"
                    >
                        {{ selectedVariant.compare_at_price }} {{ storeSettings.currency }}
                    </span>
                </div>

                <!-- Live Stock Badge (RT-3) -->
                <div v-if="product.track_inventory">
                    <span
                        v-if="!isAvailable"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-m-100 text-m-700 text-xs font-bold"
                    >
                        نفد المخزون حاليًا
                    </span>
                    <span
                        v-else-if="(selectedVariant?.stock ?? 0) <= (selectedVariant?.low_stock_threshold ?? 5)"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-y-100 text-y-800 text-xs font-bold"
                    >
                        سارع بالطلب — متبقي {{ selectedVariant?.stock }} قطع فقط!
                    </span>
                    <span
                        v-else
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-c-50 text-c-700 text-xs font-bold"
                    >
                        متوفر في المخزون ({{ selectedVariant?.stock }} قطعة)
                    </span>
                </div>

                <!-- Variant Selector -->
                <div v-if="liveVariants.length > 1" class="space-y-2">
                    <label class="block text-xs font-bold text-k-700">اختر الخيار المناسب:</label>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="v in liveVariants"
                            :key="v.id"
                            type="button"
                            @click="selectedVariantId = v.id"
                            class="px-4 py-2 rounded-xl border text-xs font-bold transition"
                            :class="selectedVariantId === v.id
                                ? 'border-kd-900 bg-kd-900 text-white'
                                : 'border-k-300 bg-surface text-k-700 hover:border-k-500'"
                        >
                            {{ v.title }}
                        </button>
                    </div>
                </div>

                <p v-if="product.description" class="text-sm text-k-600 leading-relaxed whitespace-pre-line">
                    {{ product.description }}
                </p>

                <div class="pt-3">
                    <div class="flex items-stretch gap-2">
                        <div class="flex items-center overflow-hidden rounded-2xl border border-k-300 bg-surface" dir="ltr">
                            <button type="button" class="px-3 py-3 text-lg font-bold text-k-600 hover:bg-k-100 disabled:opacity-30" :disabled="quantity <= 1" @click="quantity--">−</button>
                            <input
                                v-model.number="quantity"
                                type="number"
                                min="1"
                                :max="maxQuantity"
                                aria-label="الكمية"
                                class="w-12 border-0 text-center text-sm font-bold focus:outline-none"
                            />
                            <button type="button" class="px-3 py-3 text-lg font-bold text-k-600 hover:bg-k-100 disabled:opacity-30" :disabled="quantity >= maxQuantity" @click="quantity++">+</button>
                        </div>
                        <button
                            type="button"
                            :disabled="!isAvailable || adding"
                            class="flex-1 py-3.5 rounded-2xl text-white font-extrabold text-sm shadow-lg transition disabled:opacity-40 disabled:cursor-not-allowed"
                            :style="{ backgroundColor: storeSettings.primary_color || '#00aeef' }"
                            @click="addToCart"
                        >
                            {{ !isAvailable ? 'غير متوفر حاليًا' : adding ? 'جاري الإضافة...' : 'إضافة إلى السلة' }}
                        </button>
                    </div>
                    <p v-if="addError" class="mt-2 text-xs font-semibold text-m-600">{{ addError }}</p>
                    <Link v-if="added" href="/cart" class="mt-2 block text-center text-xs font-bold text-c-700 hover:underline">
                        ✓ تمت الإضافة — اذهب إلى السلة وأكمل الطلب ←
                    </Link>
                    <div class="text-[13px] text-k-400 mt-2 text-center">
                        SKU: <span class="font-mono">{{ selectedVariant?.sku }}</span> · يتحدث المخزون والسعر لحظيًا دون تحديث الصفحة
                    </div>
                </div>
            </div>
        </div>

        <!-- Related Products -->
        <section v-if="relatedProducts.length > 0" class="mt-12 space-y-4">
            <h2 class="text-lg font-extrabold text-k-900">منتجات مشابهة</h2>
            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
                <Link
                    v-for="rel in relatedProducts"
                    :key="rel.id"
                    :href="`/products/${rel.slug}`"
                    class="bg-surface rounded-2xl border border-k-200 p-4 hover:shadow-md transition"
                >
                    <div class="font-bold text-sm text-k-900 truncate">{{ rel.name }}</div>
                    <div class="text-xs font-extrabold text-c-600 mt-1">
                        {{ rel.variants[0]?.price }} {{ storeSettings.currency }}
                    </div>
                </Link>
            </div>
        </section>
    </StorefrontLayout>
</template>
