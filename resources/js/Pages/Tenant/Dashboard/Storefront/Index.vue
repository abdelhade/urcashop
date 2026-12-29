<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import ColorField from '@/Components/ColorField.vue';
import ImageUploader from '@/Components/ImageUploader.vue';
import OptionPills from '@/Components/OptionPills.vue';
import PaletteModal from '@/Components/storefront/PaletteModal.vue';
import PresetModal from '@/Components/storefront/PresetModal.vue';
import StorefrontPreview from '@/Components/storefront/StorefrontPreview.vue';
import ThemeModal from '@/Components/storefront/ThemeModal.vue';
import Tabs, { type TabItem } from '@/Components/Tabs.vue';
import { countErrors, type ErrorMatcher, firstTabWithErrors } from '@/composables/useTabbedForm';
import {
    applyPreset,
    type CarouselSlide,
    type ColorPalette,
    DEFAULT_ACCENT,
    FONT_FAMILIES,
    type FontKey,
    loadFont,
    PALETTES,
    type Preset,
    type SectionConfig,
    type StorefrontConfig,
    storefrontRootClass,
    type StorefrontThemeName,
    storefrontVars,
} from '@/composables/useStorefrontTheme';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';

const props = defineProps<{
    settings: { primary_color: string; storefront: StorefrontConfig };
    media: { logo: string | null; banner: string | null };
    themes: Record<StorefrontThemeName, string>;
    colorModes: Record<string, string>;
    fonts: Record<FontKey, string>;
    fontSizes: Record<string, string>;
    radii: Record<string, string>;
    densities: Record<string, string>;
    buttonStyles: Record<string, string>;
    buttonShapes: Record<string, string>;
    headerStyles: Record<string, string>;
    options: {
        reveals: Record<string, string>;
        speeds: Record<string, string>;
        cardHovers: Record<string, string>;
        buttonHovers: Record<string, string>;
        heroMotions: Record<string, string>;
        widths: Record<string, string>;
        columns: number[];
        heroHeights: Record<string, string>;
        heroAligns: Record<string, string>;
        carouselTransitions: Record<string, string>;
        carouselTextPositions: Record<string, string>;
        carouselRadii: Record<string, string>;
        carouselArrowStyles: Record<string, string>;
        carouselDotStyles: Record<string, string>;
        carouselMaxShade: number;
        heroBackgrounds: Record<string, string>;
        gradientDirections: Record<string, string>;
        titleStyles: Record<string, string>;
        imageRatios: Record<string, string>;
        cardStyles: Record<string, string>;
        footerStyles: Record<string, string>;
        thumbs: Record<string, string>;
        gallerySides: Record<string, string>;
        zooms: Record<string, string>;
        imageChanges: Record<string, string>;
        cartFeedbacks: Record<string, string>;
        carouselIntervals: number[];
        maxSlides: number;
    };
    limits: number[];
    perPage: number[];
    defaults: StorefrontConfig;
    storeName: string;
    tagline: string | null;
}>();

const clone = <T,>(value: T): T => JSON.parse(JSON.stringify(value));

const form = useForm({
    primary_color: props.settings.primary_color,
    theme: props.settings.storefront.theme,
    color_mode: props.settings.storefront.color_mode,
    colors: clone(props.settings.storefront.colors),
    design: clone(props.settings.storefront.design),
    header: clone(props.settings.storefront.header),
    motion: clone(props.settings.storefront.motion),
    layout: clone(props.settings.storefront.layout),
    cards: clone(props.settings.storefront.cards),
    footer: clone(props.settings.storefront.footer),
    extras: clone(props.settings.storefront.extras),
    home: clone(props.settings.storefront.home),
    product: clone(props.settings.storefront.product),
    product_page: clone(props.settings.storefront.product_page),
});

const err = (key: string) => (form.errors as Record<string, string | undefined>)[key];

const tabDefs: { key: string; label: string; matchers: ErrorMatcher[] }[] = [
    { key: 'look', label: 'الثيم والألوان', matchers: ['primary_color', 'theme', 'color_mode', 'colors'] },
    { key: 'design', label: 'التصميم', matchers: ['design'] },
    { key: 'motion', label: 'الحركة', matchers: ['motion'] },
    { key: 'layout', label: 'التخطيط والبطاقات', matchers: ['layout', 'cards'] },
    { key: 'brand', label: 'الهيدر والصور', matchers: ['header'] },
    { key: 'extras', label: 'الفوتر والإضافات', matchers: ['footer', 'extras'] },
    { key: 'home', label: 'الصفحة الرئيسية', matchers: ['home'] },
    { key: 'product', label: 'صفحة المنتج', matchers: ['product', 'product_page'] },
];
const tab = ref('look');
const tabs = computed<TabItem[]>(() => tabDefs.map((t) => ({ key: t.key, label: t.label, errors: countErrors(form.errors, t.matchers) })));
watch(
    () => form.errors,
    (errors) => {
        const key = firstTabWithErrors(errors, tabDefs);
        if (key) tab.value = key;
    },
);

const paletteOpen = ref(false);
const presetsOpen = ref(false);
const themesOpen = ref(false);

function selectTheme(theme: StorefrontThemeName) {
    form.theme = theme;
    themesOpen.value = false;
}

function applyGradient(palette: ColorPalette) {
    form.home.hero.gradient.from = palette.primary;
    form.home.hero.gradient.to = palette.accent;
}

function applyPalette(palette: ColorPalette) {
    form.primary_color = palette.primary;
    form.colors.accent = palette.accent;
    paletteOpen.value = false;
}

function applyPresetToForm(preset: Preset) {
    const next = applyPreset(config.value, preset);

    form.primary_color = preset.primary;
    form.theme = next.theme;
    form.color_mode = next.color_mode;
    form.colors = next.colors;
    form.design = next.design;
    form.header = next.header;
    form.motion = next.motion;
    form.layout = next.layout;
    form.cards = next.cards;
    form.footer = next.footer;
    form.home.hero.enabled = next.home.hero.enabled;
    form.home.categories.enabled = next.home.categories.enabled;
    form.home.sections = next.home.sections;
    form.product = next.product;
    form.product_page = next.product_page;

    previewMode.value = next.color_mode === 'dark' ? 'dark' : 'light';
    presetsOpen.value = false;
}

function submit() {
    form.put('/dashboard/storefront', { preserveScroll: true });
}

const uploading = ref<'logo' | 'banner' | null>(null);
const mediaError = ref<{ logo?: string; banner?: string }>({});

function uploadMedia(kind: 'logo' | 'banner', file: File) {
    uploading.value = kind;
    mediaError.value = {};

    router.post(
        `/dashboard/storefront/media/${kind}`,
        { file },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => (mediaError.value = { [kind]: errors.file ?? 'تعذر رفع الصورة.' }),
            onFinish: () => (uploading.value = null),
        },
    );
}

function removeMedia(kind: 'logo' | 'banner') {
    if (!confirm('حذف الصورة؟')) return;

    router.delete(`/dashboard/storefront/media/${kind}`, { preserveScroll: true, preserveState: true });
}

const slideInput = ref<HTMLInputElement | null>(null);
const slideBusy = ref(false);
const slideError = ref('');

function addSlide(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file) return;

    slideBusy.value = true;
    slideError.value = '';

    router.post(
        '/dashboard/storefront/slides',
        { file },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => (slideError.value = errors.file ?? 'تعذر رفع الصورة.'),
            onFinish: () => (slideBusy.value = false),
        },
    );
}

const mobileInput = ref<HTMLInputElement | null>(null);
let mobileTarget: CarouselSlide | null = null;

function pickMobileImage(slide: CarouselSlide) {
    mobileTarget = slide;
    mobileInput.value?.click();
}

function uploadMobileImage(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file || !mobileTarget) return;

    slideBusy.value = true;
    slideError.value = '';

    router.post(
        `/dashboard/storefront/slides/${mobileTarget.id}/mobile`,
        { file },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => (slideError.value = errors.file ?? 'تعذر رفع الصورة.'),
            onFinish: () => (slideBusy.value = false),
        },
    );
}

function removeMobileImage(slide: CarouselSlide) {
    router.delete(`/dashboard/storefront/slides/${slide.id}/mobile`, { preserveScroll: true, preserveState: true });
}

function deleteSlide(slide: CarouselSlide) {
    if (!confirm('حذف هذه الشريحة؟')) return;

    router.delete(`/dashboard/storefront/slides/${slide.id}`, { preserveScroll: true, preserveState: true });
}

function moveSlide(from: number, to: number) {
    const slides = form.home.carousel.slides;
    const [moved] = slides.splice(from, 1);

    if (moved) slides.splice(to, 0, moved);
}

// Uploads and deletions happen on the server right away; keep the text typed so far in the form.
watch(
    () => props.settings.storefront.home.carousel.slides,
    (stored) => {
        const typed = new Map(form.home.carousel.slides.map((s) => [s.id, s]));
        const known = new Set(stored.map((s) => s.id));
        const merged = stored.map((s) => {
            const mine = typed.get(s.id);

            return mine
                ? { ...s, title: mine.title, subtitle: mine.subtitle, button: mine.button, link: mine.link, enabled: mine.enabled, starts_at: mine.starts_at, ends_at: mine.ends_at }
                : { ...s };
        });

        // Keep the user's own order for slides that already existed.
        const order = form.home.carousel.slides.map((s) => s.id).filter((id) => known.has(id));
        merged.sort((a, b) => {
            const ia = order.indexOf(a.id);
            const ib = order.indexOf(b.id);

            return (ia === -1 ? order.length : ia) - (ib === -1 ? order.length : ib);
        });

        form.home.carousel.slides = merged;
    },
);

onMounted(() => (Object.keys(FONT_FAMILIES) as FontKey[]).forEach(loadFont));

const homeSections: { key: keyof StorefrontConfig['home']['sections']; label: string; hint: string }[] = [
    { key: 'best_sellers', label: 'الأكثر مبيعًا', hint: 'حسب الكميات المباعة في الطلبات غير الملغية' },
    { key: 'most_visited', label: 'الأكثر زيارة', hint: 'حسب عدد زيارات صفحة المنتج' },
    { key: 'new_arrivals', label: 'وصل حديثًا', hint: 'أحدث المنتجات المضافة' },
    { key: 'on_sale', label: 'عروض وتخفيضات', hint: 'منتجات لها سعر قبل الخصم أعلى من سعرها الحالي' },
];

const productSections: { key: keyof StorefrontConfig['product']; label: string; hint: string }[] = [
    { key: 'recommended', label: 'منتجات مرشحة', hint: 'من نفس التصنيف أولًا ثم من باقي المتجر' },
    { key: 'most_visited', label: 'الأكثر زيارة', hint: 'المنتجات الأعلى زيارة في المتجر' },
    { key: 'new_arrivals', label: 'الجديد', hint: 'أحدث المنتجات المضافة' },
];

const config = computed<StorefrontConfig>(() => ({
    theme: form.theme,
    color_mode: form.color_mode,
    colors: form.colors,
    design: form.design,
    header: form.header,
    motion: form.motion,
    layout: form.layout,
    cards: form.cards,
    footer: form.footer,
    extras: form.extras,
    home: form.home,
    product: form.product,
    product_page: form.product_page,
}));

const ppToggles: { key: 'show_breadcrumb' | 'show_category' | 'show_sku' | 'show_stock' | 'show_share' | 'show_trust' | 'show_buy_now' | 'sticky_gallery' | 'sticky_bar' | 'price_flash'; label: string; hint?: string }[] = [
    { key: 'show_breadcrumb', label: 'مسار التنقل أعلى الصفحة' },
    { key: 'show_category', label: 'اسم التصنيف فوق العنوان' },
    { key: 'show_stock', label: 'حالة المخزون' },
    { key: 'show_sku', label: 'رمز المنتج (SKU)' },
    { key: 'show_share', label: 'أزرار المشاركة (واتساب ونسخ الرابط)' },
    { key: 'show_trust', label: 'شارات الثقة (شحن، دفع آمن، استبدال)' },
    { key: 'show_buy_now', label: 'زر «شراء الآن» السريع', hint: 'يفتح نافذة سريعة لإدخال الاسم والهاتف والعنوان فقط وإتمام الطلب مباشرة' },
    { key: 'sticky_gallery', label: 'تثبيت الصور أثناء قراءة التفاصيل', hint: 'على الشاشات الكبيرة' },
    { key: 'sticky_bar', label: 'شريط «إضافة إلى السلة» ثابت أسفل الشاشة', hint: 'على الجوال، يظهر بعد تجاوز الزر' },
    { key: 'price_flash', label: 'وميض السعر عند تغيّره لحظيًا' },
];

const previewMode = ref<'light' | 'dark'>(form.color_mode === 'dark' ? 'dark' : 'light');
watch(
    () => form.color_mode,
    (mode) => {
        if (mode !== 'both') previewMode.value = mode;
    },
);
const previewDark = computed(() => previewMode.value === 'dark');

const palette = computed(() => (previewDark.value ? form.colors.dark : form.colors.light));
const accentDefault = props.defaults.colors.accent || DEFAULT_ACCENT;

/** Sample boxes (fonts, buttons) are rendered with the real storefront classes and variables. */
const sampleStyle = computed(() => storefrontVars(form.primary_color, config.value, previewDark.value));
const sampleClass = (design: Partial<StorefrontConfig['design']>) =>
    storefrontRootClass({ ...config.value, design: { ...form.design, ...design } }, previewDark.value);

const radiusSample: Record<string, string> = { theme: '0.75rem', none: '0', sm: '0.25rem', md: '0.625rem', lg: '1rem', xl: '1.5rem' };

const inputCls = 'w-full rounded-md border border-k-300 bg-surface px-2.5 py-1.5 text-xs focus:border-c-500 focus:outline-none';
const labelCls = 'mb-1 block text-[14px] font-bold text-k-700';
const errCls = 'mt-0.5 text-[14px] text-m-600';
const rowCls = 'flex flex-wrap items-center justify-between gap-3 rounded-lg border border-k-200 bg-k-50 px-3 py-2.5';
const groupTitleCls = 'mb-2 text-xs font-extrabold text-k-900';
const checkCls = 'size-4 rounded border-k-300 text-c-600';

function sectionOf(group: Record<string, SectionConfig>, key: string): SectionConfig {
    return group[key]!;
}
</script>

<template>
    <Head title="واجهة المتجر" />

    <DashboardLayout>
        <div class="flex flex-wrap items-end gap-2">
            <div class="me-auto">
                <h1 class="text-base font-extrabold text-k-900">واجهة المتجر</h1>
                <p class="mt-0.5 text-xs text-k-500">الثيم والألوان والخط والهيدر وأقسام الصفحة الرئيسية وصفحة المنتج.</p>
            </div>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-md border border-k-200 bg-surface px-3 py-1.5 text-xs font-bold text-k-800 hover:bg-k-100"
                @click="themesOpen = true"
            >
                🎨 اختيار الثيم
                <span class="rounded bg-c-50 px-1.5 py-0.5 text-[12px] font-extrabold text-c-700">{{ themes[form.theme] }}</span>
            </button>
            <button
                type="button"
                class="rounded-md border border-k-200 bg-surface px-3 py-1.5 text-xs font-bold text-k-800 hover:bg-k-100"
                @click="presetsOpen = true"
            >
                ✨ قوالب جاهزة
            </button>
            <a href="/" target="_blank" class="text-xs font-bold text-c-700 hover:underline">معاينة المتجر ↗</a>
        </div>
        <p v-if="form.errors.theme" :class="errCls">{{ form.errors.theme }}</p>

        <div class="grid min-h-0 flex-1 items-start gap-3 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <form novalidate class="overflow-hidden rounded-lg border border-k-200 bg-surface" @submit.prevent="submit">
                <Tabs v-model="tab" :tabs="tabs" :numbered="false">
                    <template #look>
                        <div class="space-y-5">
                            <div>
                                <div :class="groupTitleCls">الوضع (فاتح / داكن)</div>
                                <div class="grid gap-2 sm:grid-cols-3">
                                    <label
                                        v-for="(label, key) in colorModes"
                                        :key="key"
                                        class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs font-bold"
                                        :class="form.color_mode === key ? 'border-c-500 bg-c-50 text-k-900' : 'border-k-200 text-k-600 hover:bg-k-50'"
                                    >
                                        <input v-model="form.color_mode" type="radio" name="color_mode" :value="key" class="size-3.5 text-c-600" />
                                        {{ label }}
                                    </label>
                                </div>
                                <p v-if="form.errors.color_mode" :class="errCls">{{ form.errors.color_mode }}</p>
                            </div>

                            <div>
                                <div class="mb-2 flex items-center justify-between gap-2">
                                    <div class="text-xs font-extrabold text-k-900">الألوان الأساسية</div>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1.5 rounded-md border border-k-200 bg-k-50 px-2.5 py-1 text-[13px] font-bold text-k-700 hover:bg-k-100"
                                        @click="paletteOpen = true"
                                    >
                                        <span class="flex overflow-hidden rounded-full">
                                            <i class="size-3" :style="{ backgroundColor: form.primary_color }"></i>
                                            <i class="size-3" :style="{ backgroundColor: form.colors.accent }"></i>
                                        </span>
                                        اقتراحات ألوان
                                    </button>
                                </div>
                                <div class="flex flex-wrap gap-5">
                                    <ColorField v-model="form.primary_color" label="اللون الأساسي (الأزرار والروابط)" :fallback="settings.primary_color" :error="form.errors.primary_color" />
                                    <ColorField v-model="form.colors.accent" label="لون التمييز (الشارات والعناوين)" :fallback="accentDefault" :error="err('colors.accent')" />
                                </div>
                            </div>

                            <div v-for="mode in (['light', 'dark'] as const)" :key="mode">
                                <div :class="groupTitleCls">ألوان الوضع {{ mode === 'light' ? 'الفاتح' : 'الداكن' }} <span class="font-normal text-k-400">— اتركها «تلقائي» لاستخدام ألوان الثيم</span></div>
                                <div class="flex flex-wrap gap-5">
                                    <ColorField v-model="form.colors[mode].background" label="الخلفية" :fallback="mode === 'light' ? '#f6f6f7' : '#0f0e10'" nullable :error="err(`colors.${mode}.background`)" />
                                    <ColorField v-model="form.colors[mode].surface" label="البطاقات" :fallback="mode === 'light' ? '#ffffff' : '#18171b'" nullable :error="err(`colors.${mode}.surface`)" />
                                    <ColorField v-model="form.colors[mode].text" label="النص" :fallback="mode === 'light' ? '#141213' : '#f4f4f5'" nullable :error="err(`colors.${mode}.text`)" />
                                </div>
                            </div>
                        </div>
                    </template>

                    <template #design>
                        <div class="space-y-5">
                            <div>
                                <div :class="groupTitleCls">الخط</div>
                                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                    <label
                                        v-for="(label, key) in fonts"
                                        :key="key"
                                        class="cursor-pointer rounded-lg border-2 px-3 py-2 transition"
                                        :class="form.design.font === key ? 'border-c-500 bg-c-50' : 'border-k-200 hover:border-k-300'"
                                    >
                                        <input v-model="form.design.font" type="radio" name="font" :value="key" class="sr-only" />
                                        <div class="text-lg font-bold leading-snug text-k-900" :style="{ fontFamily: `${FONT_FAMILIES[key].family}, 'Cairo', sans-serif` }">متجر الأناقة ١٢٣</div>
                                        <div class="text-[13px] text-k-500" dir="ltr">{{ label }}</div>
                                    </label>
                                </div>
                                <p v-if="err('design.font')" :class="errCls">{{ err('design.font') }}</p>
                            </div>

                            <div class="grid gap-5 sm:grid-cols-2">
                                <div>
                                    <div :class="groupTitleCls">حجم الخط</div>
                                    <OptionPills v-model="form.design.font_size" :options="fontSizes" name="font_size" />
                                </div>
                                <div>
                                    <div :class="groupTitleCls">كثافة المسافات</div>
                                    <OptionPills v-model="form.design.density" :options="densities" name="density" />
                                </div>
                            </div>

                            <div>
                                <div :class="groupTitleCls">استدارة الحواف</div>
                                <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                                    <label
                                        v-for="(label, key) in radii"
                                        :key="key"
                                        class="cursor-pointer rounded-lg border-2 p-2 text-center transition"
                                        :class="form.design.radius === key ? 'border-c-500 bg-c-50' : 'border-k-200 hover:border-k-300'"
                                    >
                                        <input v-model="form.design.radius" type="radio" name="radius" :value="key" class="sr-only" />
                                        <div
                                            class="mx-auto mb-1 size-9 border-2 border-k-700 bg-k-100"
                                            :style="{ borderRadius: radiusSample[key], ...(key === 'theme' ? { borderStyle: 'dashed' } : {}) }"
                                        ></div>
                                        <div class="text-[13px] font-bold text-k-700">{{ label }}</div>
                                    </label>
                                </div>
                                <p class="mt-1 text-[13px] text-k-400">«حسب الثيم» يترك لكل ثيم استدارته الخاصة، وأي خيار آخر يفرض استدارة موحدة.</p>
                            </div>

                            <div>
                                <div :class="groupTitleCls">نمط الأزرار</div>
                                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    <label
                                        v-for="(label, key) in buttonStyles"
                                        :key="key"
                                        class="cursor-pointer rounded-lg border-2 p-2 text-center transition"
                                        :class="form.design.button_style === key ? 'border-c-500 bg-c-50' : 'border-k-200 hover:border-k-300'"
                                    >
                                        <input v-model="form.design.button_style" type="radio" name="button_style" :value="key" class="sr-only" />
                                        <div class="mb-1 py-1" :class="sampleClass({ button_style: key as never })" :style="sampleStyle">
                                            <span class="sf-btn inline-block rounded-xl px-4 py-1.5 text-xs font-bold">شراء</span>
                                        </div>
                                        <div class="text-[13px] font-bold text-k-700">{{ label }}</div>
                                    </label>
                                </div>
                            </div>

                            <div>
                                <div :class="groupTitleCls">شكل الأزرار</div>
                                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    <label
                                        v-for="(label, key) in buttonShapes"
                                        :key="key"
                                        class="cursor-pointer rounded-lg border-2 p-2 text-center transition"
                                        :class="form.design.button_shape === key ? 'border-c-500 bg-c-50' : 'border-k-200 hover:border-k-300'"
                                    >
                                        <input v-model="form.design.button_shape" type="radio" name="button_shape" :value="key" class="sr-only" />
                                        <div class="mb-1 py-1" :class="sampleClass({ button_shape: key as never })" :style="sampleStyle">
                                            <span class="sf-btn inline-block rounded-xl px-4 py-1.5 text-xs font-bold">شراء</span>
                                        </div>
                                        <div class="text-[13px] font-bold text-k-700">{{ label }}</div>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </template>

                    <template #motion>
                        <div class="space-y-5">
                            <div class="grid gap-5 sm:grid-cols-2">
                                <div>
                                    <div :class="groupTitleCls">ظهور العناصر عند التمرير</div>
                                    <OptionPills v-model="form.motion.reveal" :options="options.reveals" name="reveal" />
                                    <p class="mt-1 text-[13px] text-k-400">البطاقات والعناوين تظهر بحركة عند الوصول إليها. تتوقف تلقائيًا لمن فعّل «تقليل الحركة» في جهازه.</p>
                                </div>
                                <div>
                                    <div :class="groupTitleCls">سرعة الحركة</div>
                                    <OptionPills v-model="form.motion.speed" :options="options.speeds" name="speed" />
                                </div>
                                <div>
                                    <div :class="groupTitleCls">تأثير تمرير الماوس على بطاقة المنتج</div>
                                    <OptionPills v-model="form.motion.card_hover" :options="options.cardHovers" name="card_hover" />
                                </div>
                                <div>
                                    <div :class="groupTitleCls">تأثير الأزرار</div>
                                    <OptionPills v-model="form.motion.button_hover" :options="options.buttonHovers" name="button_hover" />
                                </div>
                                <div>
                                    <div :class="groupTitleCls">حركة البانر الرئيسي</div>
                                    <OptionPills v-model="form.motion.hero" :options="options.heroMotions" name="hero_motion" />
                                    <p class="mt-1 text-[13px] text-k-400">«تقريب بطيء» يعمل مع صورة البانر، و«تدرّج متحرك» يعمل بدونها.</p>
                                </div>
                            </div>
                            <p v-if="err('motion')" :class="errCls">{{ err('motion') }}</p>
                        </div>
                    </template>

                    <template #layout>
                        <div class="space-y-5">
                            <div class="grid gap-5 sm:grid-cols-2">
                                <div>
                                    <div :class="groupTitleCls">عرض الصفحة</div>
                                    <OptionPills v-model="form.layout.width" :options="options.widths" name="width" />
                                </div>
                                <div>
                                    <div :class="groupTitleCls">عدد أعمدة المنتجات (الشاشات الكبيرة)</div>
                                    <div class="flex flex-wrap gap-1.5">
                                        <label
                                            v-for="n in options.columns"
                                            :key="n"
                                            class="cursor-pointer rounded-md border px-3.5 py-1.5 text-xs font-bold transition"
                                            :class="form.layout.columns === n ? 'border-c-500 bg-c-50 text-k-900' : 'border-k-200 text-k-600 hover:bg-k-50'"
                                        >
                                            <input v-model.number="form.layout.columns" type="radio" name="columns" :value="n" class="sr-only" />
                                            {{ n }}
                                        </label>
                                    </div>
                                </div>
                                <div>
                                    <div :class="groupTitleCls">ارتفاع البانر الرئيسي</div>
                                    <OptionPills v-model="form.layout.hero_height" :options="options.heroHeights" name="hero_height" />
                                </div>
                                <div>
                                    <div :class="groupTitleCls">محاذاة نص البانر</div>
                                    <OptionPills v-model="form.layout.hero_align" :options="options.heroAligns" name="hero_align" />
                                </div>
                                <div class="sm:col-span-2">
                                    <div :class="groupTitleCls">شكل عناوين الأقسام</div>
                                    <OptionPills v-model="form.layout.section_title" :options="options.titleStyles" name="section_title" />
                                </div>
                            </div>

                            <div class="space-y-4 border-t border-k-200 pt-4">
                                <div :class="groupTitleCls">بطاقة المنتج</div>
                                <div class="grid gap-5 sm:grid-cols-2">
                                    <div>
                                        <div :class="labelCls">شكل الصورة</div>
                                        <OptionPills v-model="form.cards.image_ratio" :options="options.imageRatios" name="image_ratio" />
                                    </div>
                                    <div>
                                        <div :class="labelCls">نمط البطاقة</div>
                                        <OptionPills v-model="form.cards.style" :options="options.cardStyles" name="card_style" />
                                    </div>
                                </div>
                                <label :class="rowCls">
                                    <span class="text-xs font-extrabold text-k-900">إظهار اسم التصنيف</span>
                                    <input v-model="form.cards.show_category" type="checkbox" :class="checkCls" />
                                </label>
                                <label :class="rowCls">
                                    <span class="text-xs font-extrabold text-k-900">إظهار الشارات (جديد / خصم / الأكثر مبيعًا)</span>
                                    <input v-model="form.cards.show_badges" type="checkbox" :class="checkCls" />
                                </label>
                                <label :class="rowCls">
                                    <span class="text-xs font-extrabold text-k-900">إظهار السعر قبل الخصم</span>
                                    <input v-model="form.cards.show_compare_price" type="checkbox" :class="checkCls" />
                                </label>
                            </div>
                        </div>
                    </template>

                    <template #extras>
                        <div class="space-y-5">
                            <div class="space-y-2.5">
                                <div :class="groupTitleCls">الفوتر</div>
                                <div>
                                    <label :class="labelCls">نمط الفوتر</label>
                                    <OptionPills v-model="form.footer.style" :options="options.footerStyles" name="footer_style" />
                                </div>
                                <div>
                                    <label :class="labelCls">نص يظهر في الفوتر (اختياري)</label>
                                    <input v-model="form.footer.text" type="text" maxlength="200" placeholder="مثال: نشحن لكل المحافظات خلال 3 أيام" :class="inputCls" />
                                    <p v-if="err('footer.text')" :class="errCls">{{ err('footer.text') }}</p>
                                </div>
                                <label :class="rowCls">
                                    <span class="text-xs font-extrabold text-k-900">إظهار هاتف وبريد المتجر</span>
                                    <input v-model="form.footer.show_contact" type="checkbox" :class="checkCls" />
                                </label>
                            </div>

                            <div class="space-y-2.5">
                                <div :class="groupTitleCls">أزرار عائمة</div>
                                <label :class="rowCls">
                                    <span>
                                        <span class="block text-xs font-extrabold text-k-900">زر واتساب</span>
                                        <span class="block text-[13px] text-k-500">يفتح محادثة مع رقمك من أسفل الصفحة.</span>
                                    </span>
                                    <input v-model="form.extras.whatsapp.enabled" type="checkbox" :class="checkCls" />
                                </label>
                                <div v-if="form.extras.whatsapp.enabled" class="grid gap-2.5 sm:grid-cols-2">
                                    <div>
                                        <label :class="labelCls">رقم واتساب (بالصيغة الدولية)</label>
                                        <input v-model="form.extras.whatsapp.number" type="text" dir="ltr" placeholder="201001234567" :class="inputCls" />
                                        <p v-if="err('extras.whatsapp.number')" :class="errCls">{{ err('extras.whatsapp.number') }}</p>
                                    </div>
                                    <div>
                                        <label :class="labelCls">رسالة جاهزة (اختياري)</label>
                                        <input v-model="form.extras.whatsapp.message" type="text" maxlength="200" placeholder="مرحبًا، عندي استفسار عن منتج" :class="inputCls" />
                                    </div>
                                </div>
                                <label :class="rowCls">
                                    <span class="text-xs font-extrabold text-k-900">زر «العودة للأعلى»</span>
                                    <input v-model="form.extras.scroll_top" type="checkbox" :class="checkCls" />
                                </label>
                            </div>
                        </div>
                    </template>

                    <template #brand>
                        <div class="space-y-5">
                            <div class="space-y-4">
                                <div :class="groupTitleCls">الصور</div>
                                <ImageUploader
                                    label="الشعار"
                                    hint="PNG أو WEBP بخلفية شفافة، حتى 8 ميجابايت. يظهر في الهيدر بدل الحرف الأول."
                                    :url="media.logo"
                                    :busy="uploading === 'logo'"
                                    :error="mediaError.logo"
                                    @upload="uploadMedia('logo', $event)"
                                    @remove="removeMedia('logo')"
                                />
                                <p class="text-[13px] text-k-400">رفع الصور وحذفها يتم فورًا ولا يحتاج زر الحفظ. صورة البانر الرئيسي في تبويب «الصفحة الرئيسية».</p>
                            </div>

                            <div class="space-y-2.5">
                                <div :class="groupTitleCls">الهيدر</div>
                                <div>
                                    <label :class="labelCls">نمط الهيدر</label>
                                    <OptionPills v-model="form.header.style" :options="headerStyles" name="header_style" />
                                    <p v-if="err('header.style')" :class="errCls">{{ err('header.style') }}</p>
                                </div>
                                <label :class="rowCls">
                                    <span class="text-xs font-extrabold text-k-900">تثبيت الهيدر أعلى الصفحة عند التمرير</span>
                                    <input v-model="form.header.sticky" type="checkbox" :class="checkCls" />
                                </label>
                                <label :class="rowCls">
                                    <span class="text-xs font-extrabold text-k-900">إظهار اسم المتجر</span>
                                    <input v-model="form.header.show_name" type="checkbox" :class="checkCls" />
                                </label>
                                <label :class="rowCls">
                                    <span class="text-xs font-extrabold text-k-900">إظهار الشعار النصي (Tagline)</span>
                                    <input v-model="form.header.show_tagline" type="checkbox" :class="checkCls" />
                                </label>
                                <label :class="rowCls">
                                    <span class="text-xs font-extrabold text-k-900">إظهار البحث</span>
                                    <input v-model="form.header.show_search" type="checkbox" :class="checkCls" />
                                </label>
                            </div>
                        </div>
                    </template>

                    <template #home>
                        <div class="space-y-5">
                            <div class="space-y-2.5">
                                <div :class="groupTitleCls">كاروسيل الصور</div>
                                <label :class="rowCls">
                                    <span>
                                        <span class="block text-xs font-extrabold text-k-900">إظهار كاروسيل في أعلى الصفحة الرئيسية</span>
                                        <span class="block text-[13px] text-k-500">شرائح صور متحركة بعنوان وزر ورابط لكل شريحة.</span>
                                    </span>
                                    <input v-model="form.home.carousel.enabled" type="checkbox" :class="checkCls" />
                                </label>
                                <p v-if="err('home.carousel.slides')" :class="errCls">{{ err('home.carousel.slides') }}</p>

                                <template v-if="form.home.carousel.enabled || form.home.carousel.slides.length">
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <label :class="labelCls">التبديل التلقائي كل</label>
                                            <div class="flex items-center gap-2">
                                                <select v-model.number="form.home.carousel.interval" :disabled="!form.home.carousel.autoplay" :class="[inputCls, '!w-auto']">
                                                    <option v-for="n in options.carouselIntervals" :key="n" :value="n">{{ n }} ثوانٍ</option>
                                                </select>
                                                <label class="flex items-center gap-1.5 text-[13px] font-bold text-k-600">
                                                    <input v-model="form.home.carousel.autoplay" type="checkbox" :class="checkCls" />
                                                    تلقائي
                                                </label>
                                            </div>
                                        </div>
                                        <div>
                                            <label :class="labelCls">الارتفاع</label>
                                            <OptionPills v-model="form.home.carousel.height" :options="options.heroHeights" name="carousel_height" />
                                        </div>
                                        <label class="flex items-center gap-2 text-xs font-bold text-k-700">
                                            <input v-model="form.home.carousel.arrows" type="checkbox" :class="checkCls" />
                                            أسهم التنقل
                                        </label>
                                        <label class="flex items-center gap-2 text-xs font-bold text-k-700">
                                            <input v-model="form.home.carousel.dots" type="checkbox" :class="checkCls" />
                                            نقاط الشرائح
                                        </label>
                                        <label class="flex items-center gap-2 text-xs font-bold text-k-700">
                                            <input v-model="form.home.carousel.loop" type="checkbox" :class="checkCls" />
                                            تكرار لا نهائي (يعود للأولى بعد الأخيرة)
                                        </label>
                                        <label class="flex items-center gap-2 text-xs font-bold text-k-700">
                                            <input v-model="form.home.carousel.pause_on_hover" type="checkbox" :class="checkCls" />
                                            إيقاف التبديل عند تمرير الماوس
                                        </label>
                                    </div>

                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <label :class="labelCls">نوع الانتقال</label>
                                            <OptionPills v-model="form.home.carousel.transition" :options="options.carouselTransitions" name="carousel_transition" />
                                        </div>
                                        <div>
                                            <label :class="labelCls">سرعة الانتقال</label>
                                            <OptionPills v-model="form.home.carousel.speed" :options="options.speeds" name="carousel_speed" />
                                        </div>
                                        <div>
                                            <label :class="labelCls">موضع النص</label>
                                            <OptionPills v-model="form.home.carousel.text_position" :options="options.carouselTextPositions" name="carousel_text_position" />
                                        </div>
                                        <div>
                                            <label :class="labelCls">محاذاة النص</label>
                                            <OptionPills v-model="form.home.carousel.text_align" :options="options.heroAligns" name="carousel_text_align" />
                                        </div>
                                        <div>
                                            <label :class="labelCls">قوة تظليل الصور: {{ form.home.carousel.shade }}%</label>
                                            <input v-model.number="form.home.carousel.shade" type="range" min="0" :max="options.carouselMaxShade" step="5" class="w-full accent-c-600" />
                                            <p v-if="err('home.carousel.shade')" :class="errCls">{{ err('home.carousel.shade') }}</p>
                                        </div>
                                        <div>
                                            <label :class="labelCls">استدارة حواف الكاروسيل</label>
                                            <OptionPills v-model="form.home.carousel.radius" :options="options.carouselRadii" name="carousel_radius" />
                                        </div>
                                        <div>
                                            <label :class="labelCls">شكل الأسهم</label>
                                            <OptionPills v-model="form.home.carousel.arrow_style" :options="options.carouselArrowStyles" name="carousel_arrow_style" />
                                        </div>
                                        <div>
                                            <label :class="labelCls">شكل نقاط الشرائح</label>
                                            <OptionPills v-model="form.home.carousel.dot_style" :options="options.carouselDotStyles" name="carousel_dot_style" />
                                        </div>
                                    </div>

                                    <div v-for="(slide, i) in form.home.carousel.slides" :key="slide.id" class="flex gap-3 rounded-lg border border-k-200 bg-k-50 p-2.5" :class="slide.enabled === false ? 'opacity-60' : ''">
                                        <div class="w-32 shrink-0 space-y-1.5">
                                            <img v-if="slide.image_url" :src="slide.image_url" alt="" class="h-20 w-32 rounded-md object-cover" />
                                            <div class="flex items-center gap-1.5">
                                                <img v-if="slide.mobile_image_url" :src="slide.mobile_image_url" alt="" class="h-9 w-6 rounded object-cover" />
                                                <button type="button" :disabled="slideBusy" class="text-[12px] font-bold text-c-700 hover:underline disabled:opacity-50" @click="pickMobileImage(slide)">
                                                    {{ slide.mobile_image_url ? 'تغيير صورة الجوال' : '+ صورة للجوال' }}
                                                </button>
                                                <button v-if="slide.mobile_image_url" type="button" class="text-[12px] font-bold text-m-600 hover:underline" aria-label="حذف صورة الجوال" @click="removeMobileImage(slide)">×</button>
                                            </div>
                                        </div>
                                        <div class="grid min-w-0 flex-1 gap-2 sm:grid-cols-2">
                                            <input v-model="slide.title" type="text" maxlength="120" placeholder="العنوان" :class="inputCls" />
                                            <input v-model="slide.subtitle" type="text" maxlength="200" placeholder="الوصف" :class="inputCls" />
                                            <input v-model="slide.button" type="text" maxlength="40" placeholder="نص الزر (اختياري)" :class="inputCls" />
                                            <div>
                                                <input v-model="slide.link" type="text" dir="ltr" maxlength="255" placeholder="/?category=shoes أو https://..." :class="inputCls" />
                                                <p v-if="err(`home.carousel.slides.${i}.link`)" :class="errCls">{{ err(`home.carousel.slides.${i}.link`) }}</p>
                                            </div>
                                            <label class="flex items-center gap-1.5 text-[13px] font-bold text-k-700 sm:col-span-2">
                                                <input v-model="slide.enabled" type="checkbox" :class="checkCls" />
                                                الشريحة مفعّلة
                                            </label>
                                            <div class="flex flex-wrap items-center gap-2 text-[13px] text-k-500 sm:col-span-2">
                                                <label class="flex items-center gap-1">
                                                    من
                                                    <input v-model="slide.starts_at" type="date" :class="[inputCls, '!w-auto']" />
                                                </label>
                                                <label class="flex items-center gap-1">
                                                    إلى
                                                    <input v-model="slide.ends_at" type="date" :class="[inputCls, '!w-auto']" />
                                                </label>
                                                <span class="text-k-400">اختياري: جدولة ظهور الشريحة</span>
                                            </div>
                                            <p v-if="err(`home.carousel.slides.${i}.starts_at`) || err(`home.carousel.slides.${i}.ends_at`)" :class="errCls" class="sm:col-span-2">
                                                {{ err(`home.carousel.slides.${i}.ends_at`) || err(`home.carousel.slides.${i}.starts_at`) }}
                                            </p>
                                        </div>
                                        <div class="flex shrink-0 flex-col items-center justify-between">
                                            <div class="flex flex-col gap-1">
                                                <button type="button" :disabled="i === 0" class="rounded border border-k-200 px-1.5 text-xs text-k-600 hover:bg-k-100 disabled:opacity-30" aria-label="أعلى" @click="moveSlide(i, i - 1)">▲</button>
                                                <button type="button" :disabled="i === form.home.carousel.slides.length - 1" class="rounded border border-k-200 px-1.5 text-xs text-k-600 hover:bg-k-100 disabled:opacity-30" aria-label="أسفل" @click="moveSlide(i, i + 1)">▼</button>
                                            </div>
                                            <button type="button" class="text-[13px] font-bold text-m-600 hover:underline" @click="deleteSlide(slide)">حذف</button>
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            :disabled="slideBusy || form.home.carousel.slides.length >= options.maxSlides"
                                            class="rounded-md bg-kd-800 px-3 py-1.5 text-xs font-bold text-white hover:bg-kd-900 disabled:opacity-50"
                                            @click="slideInput?.click()"
                                        >
                                            {{ slideBusy ? 'جاري الرفع...' : '+ إضافة شريحة' }}
                                        </button>
                                        <span class="text-[13px] text-k-400">حتى {{ options.maxSlides }} شرائح، كل صورة حتى 8 ميجابايت (مقاس مقترح 1600×600). الرفع والحذف فوري، أما النصوص والترتيب فيُحفظان بزر «حفظ».</span>
                                        <input ref="slideInput" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" @change="addSlide" />
                                        <input ref="mobileInput" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" @change="uploadMobileImage" />
                                    </div>
                                    <p v-if="slideError" :class="errCls">{{ slideError }}</p>
                                </template>
                            </div>

                            <div class="space-y-2.5">
                                <div :class="groupTitleCls">الواجهة العلوية</div>
                                <div>
                                    <label :class="labelCls">شريط إعلان (اتركه فارغًا لإخفائه)</label>
                                    <input v-model="form.home.announcement" type="text" maxlength="160" placeholder="شحن مجاني للطلبات فوق 1000 جنيه" :class="inputCls" />
                                    <p v-if="err('home.announcement')" :class="errCls">{{ err('home.announcement') }}</p>
                                </div>
                                <label :class="rowCls">
                                    <span class="text-xs font-extrabold text-k-900">إظهار البانر الرئيسي</span>
                                    <input v-model="form.home.hero.enabled" type="checkbox" :class="checkCls" />
                                </label>
                                <div v-if="form.home.hero.enabled" class="grid gap-2.5 sm:grid-cols-2">
                                    <div>
                                        <label :class="labelCls">عنوان البانر</label>
                                        <input v-model="form.home.hero.title" type="text" maxlength="120" :placeholder="storeName" :class="inputCls" />
                                        <p v-if="err('home.hero.title')" :class="errCls">{{ err('home.hero.title') }}</p>
                                    </div>
                                    <div>
                                        <label :class="labelCls">وصف البانر</label>
                                        <input v-model="form.home.hero.subtitle" type="text" maxlength="255" placeholder="الشعار المكتوب في إعدادات المتجر" :class="inputCls" />
                                        <p v-if="err('home.hero.subtitle')" :class="errCls">{{ err('home.hero.subtitle') }}</p>
                                    </div>
                                </div>
                                <div v-if="form.home.hero.enabled" class="space-y-3 rounded-lg border border-k-200 p-3">
                                    <div>
                                        <label :class="labelCls">خلفية البانر</label>
                                        <OptionPills v-model="form.home.hero.background" :options="options.heroBackgrounds" name="hero_background" />
                                        <p v-if="err('home.hero.background')" :class="errCls">{{ err('home.hero.background') }}</p>
                                    </div>

                                    <p v-if="form.home.hero.background === 'solid'" class="text-[13px] text-k-400">لون واحد حسب الثيم واللون الأساسي للمتجر.</p>

                                    <template v-else-if="form.home.hero.background === 'gradient'">
                                        <div class="flex flex-wrap gap-5">
                                            <ColorField v-model="form.home.hero.gradient.from" label="من" :fallback="form.primary_color" nullable :error="err('home.hero.gradient.from')" />
                                            <ColorField v-model="form.home.hero.gradient.to" label="إلى" :fallback="form.colors.accent" nullable :error="err('home.hero.gradient.to')" />
                                        </div>
                                        <p class="text-[13px] text-k-400">اترك اللون «تلقائي» ليتبع اللون الأساسي (من) ولون التمييز (إلى).</p>
                                        <div>
                                            <label :class="labelCls">اتجاه التدرج</label>
                                            <OptionPills v-model="form.home.hero.gradient.direction" :options="options.gradientDirections" name="hero_gradient_direction" />
                                        </div>
                                        <div>
                                            <label :class="labelCls">تدرجات جاهزة</label>
                                            <div class="flex flex-wrap gap-2">
                                                <button
                                                    v-for="p in PALETTES"
                                                    :key="p.name"
                                                    type="button"
                                                    :title="p.name"
                                                    class="h-8 w-14 rounded-md border border-k-200 transition hover:scale-105"
                                                    :style="{ background: `linear-gradient(135deg, ${p.primary}, ${p.accent})` }"
                                                    @click="applyGradient(p)"
                                                ></button>
                                            </div>
                                        </div>
                                    </template>

                                    <template v-else>
                                        <ImageUploader
                                            label="صورة البانر"
                                            hint="مقاس مقترح 1600×600، حتى 8 ميجابايت. تظهر خلف عنوان الصفحة الرئيسية، وبدونها يظهر لون واحد."
                                            wide
                                            :url="media.banner"
                                            :busy="uploading === 'banner'"
                                            :error="mediaError.banner"
                                            @upload="uploadMedia('banner', $event)"
                                            @remove="removeMedia('banner')"
                                        />
                                        <label :class="rowCls">
                                            <span>
                                                <span class="block text-xs font-extrabold text-k-900">تظليل صورة البانر</span>
                                                <span class="block text-[13px] text-k-500">طبقة داكنة خفيفة لتوضيح النص فوق الصورة.</span>
                                            </span>
                                            <input v-model="form.home.hero.overlay" type="checkbox" :class="checkCls" />
                                        </label>
                                        <p class="text-[13px] text-k-400">رفع الصورة وحذفها يتم فورًا ولا يحتاج زر الحفظ.</p>
                                    </template>
                                </div>
                                <label :class="rowCls">
                                    <span class="text-xs font-extrabold text-k-900">إظهار قائمة التصنيفات</span>
                                    <input v-model="form.home.categories.enabled" type="checkbox" :class="checkCls" />
                                </label>
                            </div>

                            <div class="space-y-2.5">
                                <div :class="groupTitleCls">أقسام المنتجات</div>
                                <div v-for="s in homeSections" :key="s.key" :class="rowCls">
                                    <label class="flex flex-1 cursor-pointer items-center gap-3">
                                        <input v-model="sectionOf(form.home.sections, s.key).enabled" type="checkbox" :class="checkCls" />
                                        <span>
                                            <span class="block text-xs font-extrabold text-k-900">{{ s.label }}</span>
                                            <span class="block text-[13px] text-k-500">{{ s.hint }}</span>
                                        </span>
                                    </label>
                                    <label class="flex items-center gap-1.5 text-[13px] font-bold text-k-500">
                                        العدد
                                        <select v-model.number="sectionOf(form.home.sections, s.key).limit" :disabled="!sectionOf(form.home.sections, s.key).enabled" :class="[inputCls, '!w-auto']">
                                            <option v-for="n in limits" :key="n" :value="n">{{ n }}</option>
                                        </select>
                                    </label>
                                </div>

                                <div :class="rowCls">
                                    <label class="flex flex-1 cursor-pointer items-center gap-3">
                                        <input v-model="form.home.all_products.enabled" type="checkbox" :class="checkCls" />
                                        <span>
                                            <span class="block text-xs font-extrabold text-k-900">كل المنتجات</span>
                                            <span class="block text-[13px] text-k-500">الشبكة الكاملة مع التصفح بين الصفحات (تظهر دائمًا عند البحث أو اختيار تصنيف)</span>
                                        </span>
                                    </label>
                                    <label class="flex items-center gap-1.5 text-[13px] font-bold text-k-500">
                                        في الصفحة
                                        <select v-model.number="form.home.all_products.per_page" :disabled="!form.home.all_products.enabled" :class="[inputCls, '!w-auto']">
                                            <option v-for="n in perPage" :key="n" :value="n">{{ n }}</option>
                                        </select>
                                    </label>
                                </div>
                                <p v-if="err('home.all_products.enabled')" :class="errCls">{{ err('home.all_products.enabled') }}</p>
                                <p class="text-[13px] text-k-400">القسم الذي لا توجد فيه منتجات بعد (مثل «الأكثر مبيعًا» قبل أول طلب) يختفي تلقائيًا.</p>
                            </div>
                        </div>
                    </template>

                    <template #product>
                        <div class="space-y-5">
                            <div class="space-y-4">
                                <div :class="groupTitleCls">معرض الصور</div>
                                <div class="grid gap-5 sm:grid-cols-2">
                                    <div>
                                        <div :class="labelCls">مكان الصور المصغرة</div>
                                        <OptionPills v-model="form.product_page.thumbs" :options="options.thumbs" name="pp_thumbs" />
                                    </div>
                                    <div>
                                        <div :class="labelCls">موضع المعرض</div>
                                        <OptionPills v-model="form.product_page.gallery_side" :options="options.gallerySides" name="pp_side" />
                                    </div>
                                    <div>
                                        <div :class="labelCls">شكل الصورة الرئيسية</div>
                                        <OptionPills v-model="form.product_page.image_ratio" :options="options.imageRatios" name="pp_ratio" />
                                    </div>
                                    <div>
                                        <div :class="labelCls">التكبير</div>
                                        <OptionPills v-model="form.product_page.zoom" :options="options.zooms" name="pp_zoom" />
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-4 border-t border-k-200 pt-4">
                                <div :class="groupTitleCls">الحركة في صفحة المنتج</div>
                                <div class="grid gap-5 sm:grid-cols-2">
                                    <div>
                                        <div :class="labelCls">ظهور عناصر الصفحة</div>
                                        <OptionPills v-model="form.product_page.enter" :options="options.reveals" name="pp_enter" />
                                    </div>
                                    <div>
                                        <div :class="labelCls">تبديل الصورة الرئيسية</div>
                                        <OptionPills v-model="form.product_page.image_change" :options="options.imageChanges" name="pp_change" />
                                    </div>
                                    <div class="sm:col-span-2">
                                        <div :class="labelCls">عند الإضافة إلى السلة</div>
                                        <OptionPills v-model="form.product_page.cart_feedback" :options="options.cartFeedbacks" name="pp_cart" />
                                    </div>
                                </div>
                                <p class="text-[13px] text-k-400">تتوقف الحركات تلقائيًا لمن فعّل «تقليل الحركة» في جهازه.</p>
                            </div>

                            <div class="space-y-2.5 border-t border-k-200 pt-4">
                                <div :class="groupTitleCls">العناصر والخيارات</div>
                                <label v-for="t in ppToggles" :key="t.key" :class="rowCls">
                                    <span>
                                        <span class="block text-xs font-extrabold text-k-900">{{ t.label }}</span>
                                        <span v-if="t.hint" class="block text-[13px] text-k-500">{{ t.hint }}</span>
                                    </span>
                                    <input v-model="form.product_page[t.key]" type="checkbox" :class="checkCls" />
                                </label>
                                <p v-if="err('product_page')" :class="errCls">{{ err('product_page') }}</p>
                            </div>
                        </div>

                        <div class="mt-5 space-y-2.5 border-t border-k-200 pt-4">
                            <div :class="groupTitleCls">الأقسام أسفل صفحة المنتج</div>
                            <div v-for="s in productSections" :key="s.key" :class="rowCls">
                                <label class="flex flex-1 cursor-pointer items-center gap-3">
                                    <input v-model="sectionOf(form.product, s.key).enabled" type="checkbox" :class="checkCls" />
                                    <span>
                                        <span class="block text-xs font-extrabold text-k-900">{{ s.label }}</span>
                                        <span class="block text-[13px] text-k-500">{{ s.hint }}</span>
                                    </span>
                                </label>
                                <label class="flex items-center gap-1.5 text-[13px] font-bold text-k-500">
                                    العدد
                                    <select v-model.number="sectionOf(form.product, s.key).limit" :disabled="!sectionOf(form.product, s.key).enabled" :class="[inputCls, '!w-auto']">
                                        <option v-for="n in limits" :key="n" :value="n">{{ n }}</option>
                                    </select>
                                </label>
                            </div>
                        </div>
                    </template>

                    <template #footer>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[14px] text-k-400">الحفظ يشمل كل التبويبات</span>
                            <button type="submit" :disabled="form.processing" class="rounded-md bg-c-500 px-5 py-1.5 text-xs font-bold text-white hover:bg-c-600 disabled:opacity-50">
                                {{ form.processing ? 'جاري الحفظ...' : 'حفظ الإعدادات' }}
                            </button>
                        </div>
                    </template>
                </Tabs>
            </form>

            <aside class="space-y-2 lg:sticky lg:top-0">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-extrabold text-k-900">معاينة مباشرة</span>
                    <div v-if="form.color_mode === 'both'" class="flex overflow-hidden rounded-md border border-k-200 text-[13px] font-bold">
                        <button type="button" class="px-2.5 py-1" :class="previewMode === 'light' ? 'bg-kd-800 text-white' : 'bg-surface text-k-600'" @click="previewMode = 'light'">فاتح</button>
                        <button type="button" class="px-2.5 py-1" :class="previewMode === 'dark' ? 'bg-kd-800 text-white' : 'bg-surface text-k-600'" @click="previewMode = 'dark'">داكن</button>
                    </div>
                </div>
                <StorefrontPreview
                    :config="config"
                    :primary="form.primary_color"
                    :store-name="storeName"
                    :dark="previewDark"
                    :logo-url="media.logo"
                    :banner-url="media.banner"
                    class="border border-k-200"
                />
                <p v-if="palette.background || palette.text || palette.surface" class="text-[13px] text-k-400">المعاينة تستخدم ألوان الوضع {{ previewDark ? 'الداكن' : 'الفاتح' }} المخصصة.</p>
            </aside>
        </div>

        <PaletteModal v-if="paletteOpen" :primary="form.primary_color" :accent="form.colors.accent" @select="applyPalette" @close="paletteOpen = false" />
        <ThemeModal
            v-if="themesOpen"
            :themes="themes"
            :current="form.theme"
            :config="config"
            :primary="form.primary_color"
            :store-name="storeName"
            :dark="previewDark"
            :logo-url="media.logo"
            :banner-url="media.banner"
            @select="selectTheme"
            @close="themesOpen = false"
        />
        <PresetModal v-if="presetsOpen" :config="config" :store-name="storeName" :dark="previewDark" @select="applyPresetToForm" @close="presetsOpen = false" />
    </DashboardLayout>
</template>
