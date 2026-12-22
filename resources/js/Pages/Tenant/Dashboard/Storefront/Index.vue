<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import ColorField from '@/Components/ColorField.vue';
import ImageUploader from '@/Components/ImageUploader.vue';
import OptionPills from '@/Components/OptionPills.vue';
import PaletteModal from '@/Components/storefront/PaletteModal.vue';
import PresetModal from '@/Components/storefront/PresetModal.vue';
import StorefrontPreview from '@/Components/storefront/StorefrontPreview.vue';
import Tabs, { type TabItem } from '@/Components/Tabs.vue';
import { countErrors, type ErrorMatcher, firstTabWithErrors } from '@/composables/useTabbedForm';
import {
    applyPreset,
    type ColorPalette,
    DEFAULT_ACCENT,
    FONT_FAMILIES,
    type FontKey,
    loadFont,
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
    home: clone(props.settings.storefront.home),
    product: clone(props.settings.storefront.product),
});

const err = (key: string) => (form.errors as Record<string, string | undefined>)[key];

const tabDefs: { key: string; label: string; matchers: ErrorMatcher[] }[] = [
    { key: 'look', label: 'الثيم والألوان', matchers: ['primary_color', 'theme', 'color_mode', 'colors'] },
    { key: 'design', label: 'التصميم', matchers: ['design'] },
    { key: 'brand', label: 'الهيدر والصور', matchers: ['header', 'home.hero.overlay'] },
    { key: 'home', label: 'الصفحة الرئيسية', matchers: ['home'] },
    { key: 'product', label: 'صفحة المنتج', matchers: ['product'] },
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
    form.home.hero.enabled = next.home.hero.enabled;
    form.home.categories.enabled = next.home.categories.enabled;
    form.home.sections = next.home.sections;
    form.product = next.product;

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

onMounted(() => (Object.keys(FONT_FAMILIES) as FontKey[]).forEach(loadFont));

const themeInfo: Record<StorefrontThemeName, string> = {
    brutal: 'حواف حادة وحدود سميكة وظلال صلبة',
    radius: 'زوايا دائرية وظلال ناعمة',
    glass: 'أسطح شفافة بتأثير زجاجي ضبابي',
    minimal: 'بسيط ونظيف بخطوط رفيعة بلا ظلال',
    neo: 'أسطح بارزة ناعمة بنفس لون الخلفية',
    retro: 'ورق دافئ وحدود حبر وظلال مزاحة',
    luxe: 'عاجي وأسود مع خطوط ذهبية رفيعة',
};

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
    home: form.home,
    product: form.product,
}));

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
                class="rounded-md border border-k-200 bg-surface px-3 py-1.5 text-xs font-bold text-k-800 hover:bg-k-100"
                @click="presetsOpen = true"
            >
                ✨ قوالب جاهزة
            </button>
            <a href="/" target="_blank" class="text-xs font-bold text-c-700 hover:underline">معاينة المتجر ↗</a>
        </div>

        <div class="grid min-h-0 flex-1 items-start gap-3 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <form novalidate class="overflow-hidden rounded-lg border border-k-200 bg-surface" @submit.prevent="submit">
                <Tabs v-model="tab" :tabs="tabs" :numbered="false">
                    <template #look>
                        <div class="space-y-5">
                            <div>
                                <div :class="groupTitleCls">الثيم</div>
                                <div class="grid gap-2.5 sm:grid-cols-2">
                                    <label
                                        v-for="(label, key) in themes"
                                        :key="key"
                                        class="cursor-pointer overflow-hidden rounded-lg border-2 transition"
                                        :class="form.theme === key ? 'border-c-500 bg-c-50' : 'border-k-200 hover:border-k-300'"
                                    >
                                        <input v-model="form.theme" type="radio" name="theme" :value="key" class="sr-only" />
                                        <StorefrontPreview
                                            :config="{ ...config, theme: key }"
                                            :primary="form.primary_color"
                                            :store-name="storeName"
                                            :dark="previewDark"
                                            motif="classic"
                                            compact
                                        />
                                        <div class="px-3 py-2">
                                            <div class="text-xs font-extrabold text-k-900">{{ label }}</div>
                                            <div class="text-[13px] text-k-500">{{ themeInfo[key] }}</div>
                                        </div>
                                    </label>
                                </div>
                                <p v-if="form.errors.theme" :class="errCls">{{ form.errors.theme }}</p>
                            </div>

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

                    <template #brand>
                        <div class="space-y-5">
                            <div class="space-y-4">
                                <div :class="groupTitleCls">الصور</div>
                                <ImageUploader
                                    label="الشعار"
                                    hint="PNG أو WEBP بخلفية شفافة، حتى 2 ميجابايت. يظهر في الهيدر بدل الحرف الأول."
                                    :url="media.logo"
                                    :busy="uploading === 'logo'"
                                    :error="mediaError.logo"
                                    @upload="uploadMedia('logo', $event)"
                                    @remove="removeMedia('logo')"
                                />
                                <ImageUploader
                                    label="صورة البانر"
                                    hint="مقاس مقترح 1600×600، حتى 4 ميجابايت. تظهر خلف عنوان الصفحة الرئيسية."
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
                                <p class="text-[13px] text-k-400">رفع الصور وحذفها يتم فورًا ولا يحتاج زر الحفظ.</p>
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
                                <label :class="rowCls">
                                    <span class="text-xs font-extrabold text-k-900">إظهار أزرار التصنيفات</span>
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
                        <div class="space-y-2.5">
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
        <PresetModal v-if="presetsOpen" :config="config" :store-name="storeName" :dark="previewDark" @select="applyPresetToForm" @close="presetsOpen = false" />
    </DashboardLayout>
</template>
