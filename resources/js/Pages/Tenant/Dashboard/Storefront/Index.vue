<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import ColorField from '@/Components/ColorField.vue';
import StorefrontPreview from '@/Components/storefront/StorefrontPreview.vue';
import Tabs, { type TabItem } from '@/Components/Tabs.vue';
import { countErrors, type ErrorMatcher, firstTabWithErrors } from '@/composables/useTabbedForm';
import { DEFAULT_ACCENT, type SectionConfig, type StorefrontConfig, type StorefrontThemeName } from '@/composables/useStorefrontTheme';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';

const props = defineProps<{
    settings: { primary_color: string; storefront: StorefrontConfig };
    themes: Record<StorefrontThemeName, string>;
    colorModes: Record<string, string>;
    limits: number[];
    perPage: number[];
    defaults: StorefrontConfig;
    storeName: string;
}>();

const form = useForm({
    primary_color: props.settings.primary_color,
    theme: props.settings.storefront.theme,
    color_mode: props.settings.storefront.color_mode,
    colors: JSON.parse(JSON.stringify(props.settings.storefront.colors)) as StorefrontConfig['colors'],
    home: JSON.parse(JSON.stringify(props.settings.storefront.home)) as StorefrontConfig['home'],
    product: JSON.parse(JSON.stringify(props.settings.storefront.product)) as StorefrontConfig['product'],
});

const err = (key: string) => (form.errors as Record<string, string | undefined>)[key];

const tabDefs: { key: string; label: string; matchers: ErrorMatcher[] }[] = [
    { key: 'look', label: 'الثيم والألوان', matchers: ['primary_color', 'theme', 'color_mode', 'colors'] },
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

function submit() {
    form.put('/dashboard/storefront', { preserveScroll: true });
}

const themeInfo: Record<StorefrontThemeName, string> = {
    brutal: 'حواف حادة وحدود سميكة وظلال صلبة',
    radius: 'زوايا دائرية وظلال ناعمة',
    glass: 'أسطح شفافة بتأثير زجاجي ضبابي',
    minimal: 'بسيط ونظيف بخطوط رفيعة بلا ظلال',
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

const inputCls = 'w-full rounded-md border border-k-300 bg-surface px-2.5 py-1.5 text-xs focus:border-c-500 focus:outline-none';
const labelCls = 'mb-1 block text-[14px] font-bold text-k-700';
const errCls = 'mt-0.5 text-[14px] text-m-600';
const rowCls = 'flex flex-wrap items-center justify-between gap-3 rounded-lg border border-k-200 bg-k-50 px-3 py-2.5';
const groupTitleCls = 'mb-2 text-xs font-extrabold text-k-900';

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
                <p class="mt-0.5 text-xs text-k-500">الثيم والألوان وأقسام الصفحة الرئيسية وصفحة المنتج.</p>
            </div>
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
                                <div :class="groupTitleCls">الألوان الأساسية</div>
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
                                    <input v-model="form.home.hero.enabled" type="checkbox" class="size-4 rounded border-k-300 text-c-600" />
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
                                    <input v-model="form.home.categories.enabled" type="checkbox" class="size-4 rounded border-k-300 text-c-600" />
                                </label>
                            </div>

                            <div class="space-y-2.5">
                                <div :class="groupTitleCls">أقسام المنتجات</div>
                                <div v-for="s in homeSections" :key="s.key" :class="rowCls">
                                    <label class="flex flex-1 cursor-pointer items-center gap-3">
                                        <input v-model="sectionOf(form.home.sections, s.key).enabled" type="checkbox" class="size-4 rounded border-k-300 text-c-600" />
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
                                        <input v-model="form.home.all_products.enabled" type="checkbox" class="size-4 rounded border-k-300 text-c-600" />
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
                                    <input v-model="sectionOf(form.product, s.key).enabled" type="checkbox" class="size-4 rounded border-k-300 text-c-600" />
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
                <StorefrontPreview :config="config" :primary="form.primary_color" :store-name="storeName" :dark="previewDark" class="border border-k-200" />
                <p v-if="palette.background || palette.text || palette.surface" class="text-[13px] text-k-400">المعاينة تستخدم ألوان الوضع {{ previewDark ? 'الداكن' : 'الفاتح' }} المخصصة.</p>
            </aside>
        </div>
    </DashboardLayout>
</template>
