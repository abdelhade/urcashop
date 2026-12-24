<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { CarouselConfig } from '@/composables/useStorefrontTheme';

const props = defineProps<{
    carousel: CarouselConfig;
    /** Dashboard preview: no autoplay and no links. */
    preview?: boolean;
}>();

// The storefront only receives live slides; the dashboard preview also skips the ones switched off.
const slides = computed(() => props.carousel.slides.filter((s) => s.image_url && s.enabled !== false));
const index = ref(0);
const paused = ref(false);
let timer: ReturnType<typeof setInterval> | null = null;
let touchX: number | null = null;

const loop = computed(() => props.carousel.loop !== false);

const go = (to: number) => {
    const count = slides.value.length;
    if (!count) return;

    if (!loop.value && (to < 0 || to >= count)) return;

    index.value = (to + count) % count;
};

function restart() {
    if (timer) clearInterval(timer);
    timer = null;

    const reduced = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    if (props.preview || reduced || !props.carousel.autoplay || slides.value.length < 2) return;

    timer = setInterval(() => {
        if (!paused.value) go(index.value + 1);
    }, props.carousel.interval * 1000);
}

onMounted(restart);
onBeforeUnmount(() => timer && clearInterval(timer));
watch(() => [props.carousel.autoplay, props.carousel.interval, props.carousel.loop, slides.value.length], restart);
watch(
    () => slides.value.length,
    (count) => {
        if (index.value >= count) index.value = 0;
    },
);

function onTouchEnd(event: TouchEvent) {
    if (touchX === null) return;

    const dx = (event.changedTouches[0]?.clientX ?? touchX) - touchX;
    touchX = null;

    // The page is right-to-left: dragging to the right reveals the next slide.
    if (Math.abs(dx) > 50) go(index.value + (dx > 0 ? 1 : -1));
}

const isInternal = (link: string) => link.startsWith('/') && !link.startsWith('//');

const radiusClass = computed(() => ({ theme: 'rounded-3xl', none: 'rounded-none', md: 'rounded-xl', xl: 'rounded-[2rem]' })[props.carousel.radius] ?? 'rounded-3xl');

const textBox = computed(() => {
    const place = { bottom: 'bottom-0 pb-10 sm:pb-12', center: 'inset-y-0 flex flex-col justify-center', top: 'top-0 pt-8 sm:pt-10' }[props.carousel.text_position] ?? 'bottom-0 pb-10 sm:pb-12';

    return `${place} ${props.carousel.text_align === 'center' ? 'text-center' : ''}`;
});
const textInner = computed(() => (props.carousel.text_align === 'center' ? 'mx-auto' : ''));

const arrowClass = computed(
    () =>
        ({
            circle: 'rounded-full bg-black/40 backdrop-blur hover:bg-black/60',
            square: 'rounded-md bg-black/40 backdrop-blur hover:bg-black/60',
            minimal: 'bg-transparent drop-shadow-[0_1px_3px_rgb(0_0_0/0.6)] hover:scale-110',
        })[props.carousel.arrow_style] ?? 'rounded-full bg-black/40 backdrop-blur hover:bg-black/60',
);

const slideState = (i: number) => (i === index.value ? 'is-active' : i > index.value ? 'is-next' : 'is-prev');
const atStart = computed(() => !loop.value && index.value === 0);
const atEnd = computed(() => !loop.value && index.value === slides.value.length - 1);
</script>

<template>
    <section
        v-if="slides.length"
        class="sf-carousel mb-8"
        :class="radiusClass"
        :data-height="carousel.height"
        :data-transition="carousel.transition"
        :data-speed="carousel.speed"
        :style="{ '--sf-car-shade': String((carousel.shade ?? 30) / 100) }"
        aria-roledescription="carousel"
        @mouseenter="paused = carousel.pause_on_hover !== false"
        @mouseleave="paused = false"
        @touchstart.passive="touchX = $event.touches[0]?.clientX ?? null"
        @touchend="onTouchEnd"
    >
        <div v-for="(slide, i) in slides" :key="slide.id" class="sf-carousel-slide" :class="slideState(i)" :aria-hidden="i !== index">
            <picture>
                <source v-if="slide.mobile_image_url" media="(max-width: 40rem)" :srcset="slide.mobile_image_url" />
                <img :src="slide.image_url!" :alt="slide.title" class="h-full w-full object-cover" :loading="i === 0 ? 'eager' : 'lazy'" />
            </picture>
            <div class="sf-carousel-shade"></div>

            <template v-if="slide.link && !preview">
                <Link v-if="isInternal(slide.link)" :href="slide.link" class="absolute inset-0 z-[1]" :aria-label="slide.title || 'فتح'" :tabindex="i === index ? 0 : -1" />
                <a v-else :href="slide.link" class="absolute inset-0 z-[1]" :aria-label="slide.title || 'فتح'" :tabindex="i === index ? 0 : -1"></a>
            </template>

            <div v-if="slide.title || slide.subtitle || slide.button" class="pointer-events-none absolute inset-x-0 z-[2] px-6 sm:px-10" :class="textBox">
                <h2 v-if="slide.title" class="max-w-3xl text-xl font-extrabold leading-tight drop-shadow sm:text-3xl" :class="textInner">{{ slide.title }}</h2>
                <p v-if="slide.subtitle" class="mt-1.5 max-w-2xl text-sm opacity-90 drop-shadow sm:text-base" :class="textInner">{{ slide.subtitle }}</p>
                <span v-if="slide.button" class="sf-btn mt-3 inline-block rounded-xl px-5 py-2 text-xs font-bold">{{ slide.button }}</span>
            </div>
        </div>

        <template v-if="slides.length > 1">
            <template v-if="carousel.arrows">
                <button
                    type="button"
                    class="absolute right-3 top-1/2 z-[3] flex size-9 -translate-y-1/2 items-center justify-center text-white transition disabled:opacity-30"
                    :class="arrowClass"
                    :disabled="atStart"
                    aria-label="السابق"
                    @click="go(index - 1)"
                >
                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6" /></svg>
                </button>
                <button
                    type="button"
                    class="absolute left-3 top-1/2 z-[3] flex size-9 -translate-y-1/2 items-center justify-center text-white transition disabled:opacity-30"
                    :class="arrowClass"
                    :disabled="atEnd"
                    aria-label="التالي"
                    @click="go(index + 1)"
                >
                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m15 6-6 6 6 6" /></svg>
                </button>
            </template>

            <div v-if="carousel.dots" class="absolute inset-x-0 bottom-3 z-[3] flex items-center justify-center gap-1.5">
                <button
                    v-for="(slide, i) in slides"
                    :key="slide.id"
                    type="button"
                    :aria-label="`الشريحة ${i + 1}`"
                    :class="[
                        carousel.dot_style === 'numbers'
                            ? ['flex size-6 items-center justify-center rounded-full text-[11px] font-bold', i === index ? 'bg-white text-k-900' : 'bg-black/40 text-white hover:bg-black/60']
                            : carousel.dot_style === 'dashes'
                              ? ['h-1 rounded-sm bg-white transition-all', i === index ? 'w-10 opacity-100' : 'w-6 opacity-50 hover:opacity-80']
                              : ['h-2 rounded-full bg-white transition-all', i === index ? 'w-6 opacity-100' : 'w-2 opacity-50 hover:opacity-80'],
                    ]"
                    @click="go(i)"
                >
                    <template v-if="carousel.dot_style === 'numbers'">{{ i + 1 }}</template>
                </button>
            </div>
        </template>
    </section>
</template>
