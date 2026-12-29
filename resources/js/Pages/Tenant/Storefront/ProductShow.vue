<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import ImageLightbox from '@/Components/storefront/ImageLightbox.vue';
import type { CardProduct } from '@/Components/storefront/ProductCard.vue';
import ProductSection from '@/Components/storefront/ProductSection.vue';
import { FX_DEFAULTS, type StorefrontConfig } from '@/composables/useStorefrontTheme';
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
        storefront: StorefrontConfig;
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
    sections: { key: string; title: string; products: CardProduct[] }[];
}>();

const badges: Record<string, string> = { most_visited: 'رائج', new_arrivals: 'جديد' };

const page = usePage<AppPageProps>();
const tenantId = computed(() => page.props.tenant?.id);

const pp = computed(() => ({ ...FX_DEFAULTS.product_page, ...props.storeSettings.storefront.product_page }));
const ratioClass = computed(() => ({ square: 'aspect-square', portrait: 'aspect-[3/4]', landscape: 'aspect-[4/3]' })[pp.value.image_ratio]);
const imageTransition = computed(() => `sf-img-${pp.value.image_change}`);

const liveVariants = reactive<VariantDetail[]>(
    props.product.variants.map((v) => ({ ...v })),
);

const selectedVariantId = ref<number>(liveVariants[0]?.id ?? 0);
const selectedImage = ref<string | null>(props.product.images[0]?.url ?? null);
const liveNotice = ref<string | null>(null);
const priceKey = ref(0);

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

// ---------- gallery ----------
const mainImg = ref<HTMLImageElement | null>(null);
const lightboxOpen = ref(false);
const imageIndex = computed(() => Math.max(0, props.product.images.findIndex((i) => i.url === selectedImage.value)));
const lightboxImages = computed(() => props.product.images.map((i) => ({ url: i.url, alt: i.alt_text || props.product.name })));

function onImageClick() {
    if (pp.value.zoom === 'lightbox' && selectedImage.value) lightboxOpen.value = true;
}

function onMove(event: MouseEvent) {
    if (pp.value.zoom !== 'hover') return;

    const box = event.currentTarget as HTMLElement;
    const rect = box.getBoundingClientRect();
    box.style.setProperty('--zx', `${((event.clientX - rect.left) / rect.width) * 100}%`);
    box.style.setProperty('--zy', `${((event.clientY - rect.top) / rect.height) * 100}%`);
}

// ---------- add to cart + feedback ----------
const addBtn = ref<HTMLElement | null>(null);
const cartBox = ref<HTMLElement | null>(null);
const reduceMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

function replay(el: Element | null | undefined, cls: string) {
    if (!el) return;

    el.classList.remove(cls);
    void (el as HTMLElement).offsetWidth;
    el.classList.add(cls);
    el.addEventListener('animationend', () => el.classList.remove(cls), { once: true });
}

const bumpCart = () => replay(document.querySelector('[data-sf-cart]'), 'sf-bump');

/** The product picture shrinks into the cart button in the header. Returns false when there's nothing to animate. */
function flyToCart(): boolean {
    const img = mainImg.value;
    const cart = document.querySelector('[data-sf-cart]');

    if (!img || !cart) return false;

    const from = img.getBoundingClientRect();
    const to = cart.getBoundingClientRect();
    const ghost = img.cloneNode() as HTMLImageElement;

    Object.assign(ghost.style, {
        position: 'fixed',
        left: `${from.left}px`,
        top: `${from.top}px`,
        width: `${from.width}px`,
        height: `${from.height}px`,
        zIndex: '80',
        pointerEvents: 'none',
        objectFit: 'contain',
        borderRadius: '1rem',
        background: 'var(--color-surface)',
        boxShadow: '0 12px 30px rgb(0 0 0 / 0.25)',
        transform: 'none',
    });
    document.body.appendChild(ghost);

    const dx = to.left + to.width / 2 - (from.left + from.width / 2);
    const dy = to.top + to.height / 2 - (from.top + from.height / 2);

    ghost
        .animate(
            [
                { transform: 'translate(0, 0) scale(1)', opacity: 1 },
                { transform: `translate(${dx}px, ${dy}px) scale(0.08)`, opacity: 0.35 },
            ],
            { duration: 750, easing: 'cubic-bezier(0.55, 0, 0.75, 0.35)' },
        )
        .addEventListener('finish', () => {
            ghost.remove();
            bumpCart();
        });

    return true;
}

function playFeedback() {
    const mode = pp.value.cart_feedback;

    if (mode === 'none' || reduceMotion()) return;
    if (mode === 'fly' && flyToCart()) return;

    replay(addBtn.value, 'sf-pop');
    bumpCart();
}

const buyNowOpen = ref(false);
const buyNowForm = useForm({
    product_variant_id: 0,
    quantity: 1,
    customer_name: '',
    customer_phone: '',
    address_line: '',
});

const buyNowTotal = computed(() => (Number(selectedVariant.value?.price ?? 0) * Number(quantity.value || 1)).toFixed(2));

function openBuyNow() {
    if (!selectedVariant.value || !isAvailable.value) return;
    buyNowForm.clearErrors();
    buyNowForm.product_variant_id = selectedVariant.value.id;
    buyNowForm.quantity = quantity.value;
    buyNowOpen.value = true;
}

function submitBuyNow() {
    if (!selectedVariant.value) return;
    buyNowForm.product_variant_id = selectedVariant.value.id;
    buyNowForm.quantity = quantity.value;
    buyNowForm.post('/quick-order', {
        preserveScroll: true,
        onSuccess: () => {
            buyNowOpen.value = false;
        },
    });
}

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
            onSuccess: () => {
                added.value = true;
                nextTick(playFeedback);
            },
            onError: (errors) => (addError.value = errors.quantity || errors.variant_id || 'تعذرت الإضافة إلى السلة.'),
        },
    );
}

// ---------- sticky add-to-cart bar (phones) ----------
const showBar = ref(false);
let barObserver: IntersectionObserver | null = null;

// ---------- share ----------
const copied = ref(false);
const whatsappShare = computed(() => `https://wa.me/?text=${encodeURIComponent(`${props.product.name} ${typeof window === 'undefined' ? '' : window.location.href}`)}`);

async function copyLink() {
    try {
        await navigator.clipboard.writeText(window.location.href);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        // Clipboard access can be denied; the WhatsApp button still works.
    }
}

// ---------- live updates ----------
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
    if (pp.value.sticky_bar && cartBox.value && 'IntersectionObserver' in window) {
        barObserver = new IntersectionObserver(([entry]) => {
            showBar.value = !!entry && !entry.isIntersecting && entry.boundingClientRect.top < 0;
        });
        barObserver.observe(cartBox.value);
    }

    if (!window.Echo || !tenantId.value) return;

    channelName = `tenant.${tenantId.value}.product.${props.product.id}`;
    window.Echo.channel(channelName)
        .listen('.stock.updated', (payload: { variant_id: number; available: number; in_stock: boolean }) => {
            const target = liveVariants.find((v) => v.id === payload.variant_id);
            if (target) {
                target.stock = payload.available;
                priceKey.value++;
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
                priceKey.value++;
                flashLiveNotice(`تم تحديث السعر لحظيًا إلى ${payload.new_price} ${props.storeSettings.currency}`);
            }
        });
});

onBeforeUnmount(() => {
    barObserver?.disconnect();

    if (window.Echo && channelName) {
        window.Echo.leave(channelName);
    }
});
</script>

<template>
    <Head :title="`${product.name} — ${storeSettings.store_name}`" />

    <StorefrontLayout :store-settings="storeSettings">
        <div :class="pp.enter !== 'none' ? `sf-pp-enter-${pp.enter}` : ''">
            <div v-if="pp.show_breadcrumb" class="sf-pp-item mb-4 flex items-center gap-2 text-xs text-k-500" style="--i: 0">
                <Link href="/" class="hover:text-k-900">الرئيسية</Link>
                <template v-if="product.category">
                    <span>/</span>
                    <Link :href="`/?category=${product.category.slug}`" class="hover:text-k-900">
                        {{ product.category.name }}
                    </Link>
                </template>
                <span>/</span>
                <span class="font-semibold text-k-900">{{ product.name }}</span>
            </div>

            <Transition name="sf-img-fade">
                <div v-if="liveNotice" class="mb-6 flex items-center justify-between rounded-2xl bg-c-600 px-4 py-3 text-xs font-bold text-white shadow-md">
                    <span>⚡ {{ liveNotice }}</span>
                </div>
            </Transition>

            <div class="grid gap-8 rounded-3xl border border-k-200 bg-surface p-6 sm:p-8 lg:grid-cols-12">
                <!-- Gallery -->
                <div
                    class="sf-pp-item lg:col-span-6"
                    :class="[pp.gallery_side === 'end' ? 'lg:order-last' : '', pp.sticky_gallery ? 'lg:sticky lg:top-24 lg:self-start' : '']"
                    style="--i: 1"
                >
                    <div class="flex flex-col gap-3" :class="pp.thumbs === 'side' ? 'lg:flex-row' : ''">
                        <div
                            class="relative order-1 w-full overflow-hidden rounded-2xl border border-k-200 bg-k-100"
                            :class="[ratioClass, pp.zoom === 'hover' ? 'sf-zoom-hover' : '', pp.zoom === 'lightbox' && selectedImage ? 'cursor-zoom-in' : '', pp.thumbs === 'side' ? 'lg:order-2 lg:flex-1' : '']"
                            @click="onImageClick"
                            @mousemove="onMove"
                        >
                            <Transition :name="imageTransition" mode="out-in">
                                <img
                                    v-if="selectedImage"
                                    :key="selectedImage"
                                    ref="mainImg"
                                    :src="selectedImage"
                                    :alt="product.name"
                                    class="sf-zoom-img h-full w-full object-contain"
                                    :style="{ transformOrigin: 'var(--zx, 50%) var(--zy, 50%)' }"
                                />
                                <div v-else class="flex h-full w-full items-center justify-center font-bold text-k-400">
                                    {{ product.name }}
                                </div>
                            </Transition>
                        </div>

                        <div
                            v-if="pp.thumbs !== 'none' && product.images.length > 1"
                            class="order-2 flex gap-2 overflow-x-auto"
                            :class="pp.thumbs === 'side' ? 'lg:order-1 lg:max-h-[32rem] lg:flex-col lg:overflow-y-auto lg:overflow-x-hidden' : ''"
                        >
                            <button
                                v-for="img in product.images"
                                :key="img.id"
                                type="button"
                                class="h-16 w-16 flex-shrink-0 overflow-hidden rounded-xl border-2 transition"
                                :class="selectedImage === img.url ? 'border-c-600' : 'border-transparent opacity-70 hover:opacity-100'"
                                @click="selectedImage = img.url"
                            >
                                <img :src="img.url" :alt="img.alt_text || product.name" class="h-full w-full bg-k-100 object-contain" />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Details -->
                <div class="space-y-5 lg:col-span-6">
                    <div class="sf-pp-item" style="--i: 2">
                        <span v-if="product.category && pp.show_category" class="mb-1 inline-block text-xs font-bold text-c-600">
                            {{ product.category.name }}
                        </span>
                        <h1 class="text-2xl font-extrabold text-k-900 sm:text-3xl">{{ product.name }}</h1>
                    </div>

                    <!-- Price -->
                    <div class="sf-pp-item flex items-baseline gap-3" style="--i: 3">
                        <span :key="priceKey" class="px-1 text-3xl font-extrabold text-k-900" :class="pp.price_flash && priceKey > 0 ? 'sf-price-flash' : ''">
                            {{ selectedVariant?.price }} {{ storeSettings.currency }}
                        </span>
                        <span v-if="selectedVariant?.compare_at_price" class="text-base text-k-400 line-through">
                            {{ selectedVariant.compare_at_price }} {{ storeSettings.currency }}
                        </span>
                    </div>

                    <!-- Live Stock Badge (RT-3) -->
                    <div v-if="product.track_inventory && pp.show_stock" class="sf-pp-item" style="--i: 4">
                        <span v-if="!isAvailable" class="inline-flex items-center gap-1.5 rounded-full bg-m-100 px-3 py-1 text-xs font-bold text-m-700">
                            نفد المخزون حاليًا
                        </span>
                        <span
                            v-else-if="(selectedVariant?.stock ?? 0) <= (selectedVariant?.low_stock_threshold ?? 5)"
                            class="inline-flex items-center gap-1.5 rounded-full bg-y-100 px-3 py-1 text-xs font-bold text-y-800"
                        >
                            سارع بالطلب — متبقي {{ selectedVariant?.stock }} قطع فقط!
                        </span>
                        <span v-else class="inline-flex items-center gap-1.5 rounded-full bg-c-50 px-3 py-1 text-xs font-bold text-c-700">
                            متوفر في المخزون ({{ selectedVariant?.stock }} قطعة)
                        </span>
                    </div>

                    <!-- Variant Selector -->
                    <div v-if="liveVariants.length > 1" class="sf-pp-item space-y-2" style="--i: 5">
                        <label class="block text-xs font-bold text-k-700">اختر الخيار المناسب:</label>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="v in liveVariants"
                                :key="v.id"
                                type="button"
                                class="rounded-xl border px-4 py-2 text-xs font-bold transition"
                                :class="selectedVariantId === v.id ? 'border-kd-900 bg-kd-900 text-white' : 'border-k-300 bg-surface text-k-700 hover:border-k-500'"
                                @click="selectedVariantId = v.id"
                            >
                                {{ v.title }}
                            </button>
                        </div>
                    </div>

                    <p v-if="product.description" class="sf-pp-item whitespace-pre-line text-sm leading-relaxed text-k-600" style="--i: 6">
                        {{ product.description }}
                    </p>

                    <div ref="cartBox" class="sf-pp-item pt-3" style="--i: 7">
                        <div class="flex items-stretch gap-2">
                            <div class="flex items-center overflow-hidden rounded-2xl border border-k-300 bg-surface" dir="ltr">
                                <button type="button" class="px-3 py-3 text-lg font-bold text-k-600 hover:bg-k-100 disabled:opacity-30" :disabled="quantity <= 1" @click="quantity--">−</button>
                                <input v-model.number="quantity" type="number" min="1" :max="maxQuantity" aria-label="الكمية" class="w-12 border-0 text-center text-sm font-bold focus:outline-none" />
                                <button type="button" class="px-3 py-3 text-lg font-bold text-k-600 hover:bg-k-100 disabled:opacity-30" :disabled="quantity >= maxQuantity" @click="quantity++">+</button>
                            </div>
                            <button
                                ref="addBtn"
                                type="button"
                                :disabled="!isAvailable || adding"
                                class="sf-btn flex-1 rounded-2xl py-3.5 text-sm font-extrabold shadow-lg disabled:cursor-not-allowed disabled:opacity-40"
                                @click="addToCart"
                            >
                                {{ !isAvailable ? 'غير متوفر حاليًا' : adding ? 'جاري الإضافة...' : 'إضافة إلى السلة' }}
                            </button>
                        </div>
                        <button
                            v-if="pp.show_buy_now"
                            type="button"
                            :disabled="!isAvailable"
                            class="mt-2.5 w-full rounded-2xl border-2 border-k-900 bg-k-900 py-3.5 text-sm font-extrabold text-white transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-40"
                            @click="openBuyNow"
                        >
                            شراء الآن
                        </button>
                        <p v-if="addError" class="mt-2 text-xs font-semibold text-m-600">{{ addError }}</p>
                        <Link v-if="added" href="/cart" class="mt-2 block text-center text-xs font-bold text-c-700 hover:underline">
                            ✓ تمت الإضافة — اذهب إلى السلة وأكمل الطلب ←
                        </Link>
                        <div v-if="pp.show_sku" class="mt-2 text-center text-[13px] text-k-400">
                            SKU: <span class="font-mono">{{ selectedVariant?.sku }}</span>
                        </div>
                    </div>

                    <div v-if="pp.show_trust" class="sf-pp-item grid grid-cols-3 gap-2 text-center text-[13px] font-bold text-k-600" style="--i: 8">
                        <div class="rounded-xl border border-k-200 bg-k-50 px-2 py-3">
                            <svg viewBox="0 0 24 24" class="mx-auto mb-1 size-5 text-c-600" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7zM7 19a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3Zm10 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3Z" /></svg>
                            شحن لكل المحافظات
                        </div>
                        <div class="rounded-xl border border-k-200 bg-k-50 px-2 py-3">
                            <svg viewBox="0 0 24 24" class="mx-auto mb-1 size-5 text-c-600" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6zM9 12l2 2 4-4" /></svg>
                            دفع آمن
                        </div>
                        <div class="rounded-xl border border-k-200 bg-k-50 px-2 py-3">
                            <svg viewBox="0 0 24 24" class="mx-auto mb-1 size-5 text-c-600" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12a8 8 0 0 1 14-5.3M20 12a8 8 0 0 1-14 5.3M18 3v4h-4M6 21v-4h4" /></svg>
                            استبدال واسترجاع
                        </div>
                    </div>

                    <div v-if="pp.show_share" class="sf-pp-item flex flex-wrap items-center gap-2 text-xs" style="--i: 9">
                        <span class="font-bold text-k-500">مشاركة:</span>
                        <a :href="whatsappShare" target="_blank" rel="noopener noreferrer" class="rounded-lg bg-[#25d366] px-3 py-1.5 font-bold text-white hover:opacity-90">واتساب</a>
                        <button type="button" class="rounded-lg border border-k-200 px-3 py-1.5 font-bold text-k-700 hover:bg-k-100" @click="copyLink">
                            {{ copied ? '✓ تم النسخ' : 'نسخ الرابط' }}
                        </button>
                    </div>
                </div>
            </div>

            <div v-if="sections.length" class="mt-12 space-y-10">
                <ProductSection
                    v-for="section in sections"
                    :key="section.key"
                    :title="section.title"
                    :products="section.products"
                    :currency="storeSettings.currency"
                    :badge="badges[section.key]"
                />
            </div>
        </div>

        <Transition name="sf-stickybar">
            <div v-if="pp.sticky_bar && showBar" class="fixed inset-x-0 bottom-0 z-40 border-t border-k-200 bg-surface px-4 py-3 shadow-[0_-8px_24px_-12px_rgb(0_0_0/0.3)] lg:hidden">
                <div class="flex items-center gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-xs font-bold text-k-900">{{ product.name }}</div>
                        <div class="text-sm font-extrabold text-k-900">{{ selectedVariant?.price }} {{ storeSettings.currency }}</div>
                    </div>
                    <button type="button" :disabled="!isAvailable || adding" class="sf-btn rounded-xl px-5 py-2.5 text-xs font-extrabold disabled:opacity-40" @click="addToCart">
                        {{ !isAvailable ? 'غير متوفر' : adding ? 'جاري الإضافة...' : 'إضافة إلى السلة' }}
                    </button>
                </div>
            </div>
        </Transition>

        <ImageLightbox v-if="lightboxOpen" :images="lightboxImages" :index="imageIndex" @update:index="(i) => (selectedImage = product.images[i]?.url ?? null)" @close="lightboxOpen = false" />

        <div
            v-if="buyNowOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
            @click.self="buyNowOpen = false"
        >
            <form class="w-full max-w-md rounded-2xl bg-surface p-6 text-k-900 shadow-2xl" @submit.prevent="submitBuyNow">
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-extrabold">شراء الآن</h3>
                        <p class="mt-0.5 text-xs text-k-500">
                            {{ product.name }} · الكمية {{ quantity }} ·
                            <span class="font-bold text-k-900">{{ buyNowTotal }} {{ storeSettings.currency }}</span>
                        </p>
                    </div>
                    <button type="button" class="rounded-lg px-2 py-1 text-sm font-bold text-k-500 hover:bg-k-100" @click="buyNowOpen = false">✕</button>
                </div>

                <div class="space-y-3">
                    <div>
                        <label class="mb-1 block text-xs font-bold text-k-700">الاسم</label>
                        <input
                            v-model="buyNowForm.customer_name"
                            type="text"
                            required
                            autofocus
                            placeholder="الاسم بالكامل"
                            class="w-full rounded-xl border border-k-300 bg-surface px-3.5 py-2.5 text-sm focus:border-c-500 focus:outline-none"
                        />
                        <p v-if="buyNowForm.errors.customer_name" class="mt-1 text-xs text-m-600">{{ buyNowForm.errors.customer_name }}</p>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-bold text-k-700">رقم التليفون</label>
                        <input
                            v-model="buyNowForm.customer_phone"
                            type="tel"
                            required
                            dir="ltr"
                            placeholder="01xxxxxxxxx"
                            class="w-full rounded-xl border border-k-300 bg-surface px-3.5 py-2.5 text-sm focus:border-c-500 focus:outline-none"
                        />
                        <p v-if="buyNowForm.errors.customer_phone" class="mt-1 text-xs text-m-600">{{ buyNowForm.errors.customer_phone }}</p>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-bold text-k-700">العنوان</label>
                        <textarea
                            v-model="buyNowForm.address_line"
                            rows="2"
                            required
                            placeholder="المحافظة، المنطقة، الشارع، رقم العمارة والشقة"
                            class="w-full rounded-xl border border-k-300 bg-surface px-3.5 py-2.5 text-sm focus:border-c-500 focus:outline-none"
                        ></textarea>
                        <p v-if="buyNowForm.errors.address_line" class="mt-1 text-xs text-m-600">{{ buyNowForm.errors.address_line }}</p>
                    </div>

                    <p v-if="(buyNowForm.errors as Record<string, string>).cart" class="text-xs font-semibold text-m-600">
                        {{ (buyNowForm.errors as Record<string, string>).cart }}
                    </p>
                </div>

                <div class="mt-5 flex items-center gap-2">
                    <button
                        type="submit"
                        :disabled="buyNowForm.processing"
                        class="sf-btn flex-1 rounded-xl py-3 text-sm font-extrabold disabled:opacity-60"
                    >
                        {{ buyNowForm.processing ? 'جاري إرسال الطلب...' : 'تأكيد الطلب (الدفع عند الاستلام)' }}
                    </button>
                    <button
                        type="button"
                        class="rounded-xl border border-k-300 px-4 py-3 text-xs font-bold text-k-700 hover:bg-k-100"
                        @click="buyNowOpen = false"
                    >
                        إلغاء
                    </button>
                </div>
            </form>
        </div>
    </StorefrontLayout>
</template>
