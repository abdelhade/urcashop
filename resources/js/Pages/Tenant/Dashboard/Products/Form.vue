<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Tabs, { type TabItem } from '@/Components/Tabs.vue';
import { countErrors, firstTabWithErrors, revealFirstInvalid, type ErrorMatcher } from '@/composables/useTabbedForm';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import type { AppPageProps } from '@/types';

interface VariantFormRow {
    id?: number;
    title: string;
    sku: string;
    price: string | number;
    compare_at_price: string | number | null;
    stock: number;
    low_stock_threshold: number;
}

const props = defineProps<{
    product: {
        id: number;
        category_id: number | null;
        name: string;
        slug: string;
        description: string | null;
        status: 'draft' | 'active' | 'archived';
        track_inventory: boolean;
        seo_title: string | null;
        seo_description: string | null;
        variants: VariantFormRow[];
        images: { id: number; path: string; url: string }[];
    } | null;
    categories: { id: number; name: string; parent_id: number | null }[];
    canCreateMore: boolean;
    planLimit: number | null;
}>();

const page = usePage<AppPageProps>();
const currency = computed(() => page.props.tenant?.currency || 'EGP');
const isEdit = computed(() => Boolean(props.product));

const form = useForm({
    name: props.product?.name ?? '',
    slug: props.product?.slug ?? '',
    category_id: (props.product?.category_id ?? '') as number | '',
    description: props.product?.description ?? '',
    status: props.product?.status ?? 'active',
    track_inventory: props.product?.track_inventory ?? true,
    seo_title: props.product?.seo_title ?? '',
    seo_description: props.product?.seo_description ?? '',
    variants: (props.product?.variants?.length
        ? props.product.variants.map((v) => ({
              id: v.id,
              title: v.title,
              sku: v.sku,
              price: String(v.price),
              compare_at_price: v.compare_at_price !== null && v.compare_at_price !== undefined ? String(v.compare_at_price) : '',
              stock: v.stock,
              low_stock_threshold: v.low_stock_threshold,
          }))
        : [
              {
                  id: undefined as number | undefined,
                  title: 'افتراضي',
                  sku: `SKU-${Math.floor(1000 + Math.random() * 9000)}`,
                  price: '',
                  compare_at_price: '',
                  stock: 10,
                  low_stock_threshold: 5,
              },
          ]) as VariantFormRow[],
    image_urls: props.product?.images?.length ? props.product.images.map((i) => i.path) : [''],
    uploaded_images: [] as File[],
});

// ---- Tabs: كل تاب له مهمة واحدة صغيرة ----
const tabDefs: { key: string; label: string; matchers: ErrorMatcher[] }[] = [
    { key: 'info', label: 'المعلومات', matchers: ['name', 'slug', 'category_id'] },
    { key: 'details', label: 'الوصف والنشر', matchers: ['description', 'status'] },
    { key: 'variants', label: 'المتغيرات والأسعار', matchers: [/^variants(\.\d+\.(id|title|sku|price|compare_at_price))?$/] },
    { key: 'stock', label: 'المخزون', matchers: ['track_inventory', /^variants\.\d+\.(stock|low_stock_threshold)$/] },
    { key: 'images', label: 'الصور', matchers: ['image_urls', 'uploaded_images'] },
    { key: 'seo', label: 'SEO', matchers: ['seo_title', 'seo_description'] },
];

const tab = ref('info');
const formEl = ref<HTMLFormElement | null>(null);

const tabs = computed<TabItem[]>(() =>
    tabDefs.map((t) => ({ key: t.key, label: t.label, errors: countErrors(form.errors, t.matchers) })),
);

watch(
    () => form.errors,
    (errors) => {
        const key = firstTabWithErrors(errors, tabDefs);
        if (key) tab.value = key;
    },
);

function addVariant() {
    form.variants.push({
        title: '',
        sku: `SKU-${Math.floor(1000 + Math.random() * 9000)}`,
        price: form.variants[0]?.price ?? '',
        compare_at_price: '',
        stock: 5,
        low_stock_threshold: 5,
    });
}

function removeVariant(index: number) {
    if (form.variants.length > 1) {
        form.variants.splice(index, 1);
    }
}

function addImageUrl() {
    form.image_urls.push('');
}

const MAX_IMAGES = 5;
const imagesNotice = ref('');

function onFilesSelected(event: Event) {
    const input = event.target as HTMLInputElement;
    if (!input.files) {
        return;
    }

    const urlsCount = form.image_urls.filter((u) => u && u.trim() !== '').length;
    const allowed = Math.max(0, MAX_IMAGES - urlsCount);
    const files = Array.from(input.files);

    imagesNotice.value = files.length > allowed ? `الحد الأقصى ${MAX_IMAGES} صور للمنتج، تم اختيار أول ${allowed} فقط.` : '';
    form.uploaded_images = files.slice(0, allowed);

    if (files.length > allowed) {
        input.value = '';
    }
}

async function submit() {
    if (await revealFirstInvalid(formEl.value, (key) => (tab.value = key))) {
        return;
    }

    const payload = {
        ...form.data(),
        category_id: form.category_id === '' ? null : form.category_id,
        variants: form.variants.map((v) => ({
            ...v,
            compare_at_price: v.compare_at_price === '' ? null : v.compare_at_price,
        })),
        image_urls: form.image_urls.filter((u) => u && u.trim() !== ''),
    };

    if (isEdit.value && props.product) {
        form.transform(() => payload).post(`/dashboard/products/${props.product.id}`, {
            forceFormData: true,
        });
    } else {
        form.transform(() => payload).post('/dashboard/products', {
            forceFormData: true,
        });
    }
}

const inputCls = 'w-full rounded-md border border-k-300 bg-surface px-2.5 py-1.5 text-xs focus:border-c-500 focus:outline-none';
const labelCls = 'mb-1 block text-xs font-bold text-k-700';
const errCls = 'mt-0.5 text-[14px] text-m-600';
</script>

<template>
    <Head :title="isEdit ? 'تعديل منتج' : 'منتج جديد'" />

    <DashboardLayout>
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-base font-extrabold text-k-900">
                    {{ isEdit ? `تعديل: ${product?.name}` : 'إضافة منتج جديد' }}
                </h1>
                <p class="mt-0.5 text-xs text-k-500">أي تغيير في السعر أو المخزون يُبث لحظيًا لزوار صفحة المنتج عبر Reverb</p>
            </div>
            <Link href="/dashboard/products" class="text-xs font-bold text-k-600 hover:text-k-900">← العودة للمنتجات</Link>
        </div>

        <div
            v-if="!canCreateMore && !isEdit"
            class="rounded-lg border border-(color:--color-y-200) bg-y-50 p-4 text-sm font-semibold text-y-900"
        >
            لقد وصلت للحد الأقصى للمنتجات في باقتك الحالية ({{ planLimit }} منتج). يرجى ترقية الباقة لإضافة المزيد.
        </div>

        <form
            v-else
            ref="formEl"
            novalidate
            class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-lg border border-k-200 bg-surface"
            @submit.prevent="submit"
        >
            <Tabs v-model="tab" :tabs="tabs" fill class="flex-1">
                <!-- 1. المعلومات -->
                <template #info>
                    <div class="grid max-w-3xl gap-3 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label :class="labelCls">اسم المنتج</label>
                            <input v-model="form.name" type="text" required placeholder="قميص قطن مصري فاخر" :class="inputCls" />
                            <p v-if="form.errors.name" :class="errCls">{{ form.errors.name }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">الرابط المختصر (Slug - اختياري)</label>
                            <input v-model="form.slug" type="text" dir="ltr" placeholder="egyptian-cotton-shirt" :class="[inputCls, 'font-mono']" />
                            <p v-if="form.errors.slug" :class="errCls">{{ form.errors.slug }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">التصنيف</label>
                            <select v-model="form.category_id" :class="inputCls">
                                <option value="">— بدون تصنيف —</option>
                                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                            </select>
                            <p v-if="form.errors.category_id" :class="errCls">{{ form.errors.category_id }}</p>
                        </div>
                    </div>
                </template>

                <!-- 2. الوصف والنشر -->
                <template #details>
                    <div class="grid max-w-3xl gap-3">
                        <div>
                            <label :class="labelCls">حالة النشر</label>
                            <select v-model="form.status" :class="[inputCls, 'sm:max-w-xs']">
                                <option value="active">نشط (منشور في المتجر)</option>
                                <option value="draft">مسودة (غير منشور)</option>
                                <option value="archived">مؤرشف</option>
                            </select>
                            <p v-if="form.errors.status" :class="errCls">{{ form.errors.status }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">وصف المنتج</label>
                            <textarea v-model="form.description" rows="6" placeholder="اكتب مواصفات ومميزات المنتج..." :class="inputCls"></textarea>
                            <p v-if="form.errors.description" :class="errCls">{{ form.errors.description }}</p>
                        </div>
                    </div>
                </template>

                <!-- 3. المتغيرات والأسعار -->
                <template #variants>
                    <div class="space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs text-k-500">متغير واحد للمنتج البسيط، أو عدة متغيرات للمقاسات والألوان. الأسعار بعملة المتجر ({{ currency }}).</p>
                            <button type="button" class="shrink-0 rounded-md bg-c-50 px-3 py-1 text-xs font-bold text-c-700 hover:bg-c-100" @click="addVariant">
                                + متغير
                            </button>
                        </div>

                        <div class="hidden grid-cols-12 gap-2 px-1 text-[14px] font-bold text-k-500 lg:grid">
                            <span class="col-span-3">اسم المتغير</span>
                            <span class="col-span-3">رمز SKU</span>
                            <span class="col-span-3">السعر ({{ currency }})</span>
                            <span class="col-span-2">سعر قبل الخصم</span>
                        </div>

                        <div
                            v-for="(variant, idx) in form.variants"
                            :key="idx"
                            class="grid grid-cols-2 gap-2 rounded-md border border-k-200 bg-k-50 p-2 lg:grid-cols-12 lg:items-center"
                        >
                            <input v-model="variant.title" type="text" required placeholder="أبيض / L" aria-label="اسم المتغير" :class="[inputCls, 'lg:col-span-3']" />
                            <input v-model="variant.sku" type="text" required dir="ltr" aria-label="رمز SKU" :class="[inputCls, 'font-mono lg:col-span-3']" />
                            <input v-model="variant.price" type="number" step="0.01" min="0" required placeholder="السعر" aria-label="السعر" :class="[inputCls, 'lg:col-span-3']" />
                            <input v-model="variant.compare_at_price" type="number" step="0.01" min="0" placeholder="قبل الخصم" aria-label="سعر قبل الخصم" :class="[inputCls, 'lg:col-span-2']" />
                            <button
                                v-if="form.variants.length > 1"
                                type="button"
                                class="rounded-md bg-m-100 px-2 py-1.5 text-xs font-bold text-m-700 hover:bg-m-200 lg:col-span-1"
                                title="حذف المتغير"
                                @click="removeVariant(idx)"
                            >
                                ×
                            </button>
                            <div class="col-span-full text-[14px] text-m-600 empty:hidden">
                                <template v-for="field in ['title', 'sku', 'price', 'compare_at_price']" :key="field">
                                    <span v-if="form.errors[`variants.${idx}.${field}` as keyof typeof form.errors]" class="me-3">
                                        {{ form.errors[`variants.${idx}.${field}` as keyof typeof form.errors] }}
                                    </span>
                                </template>
                            </div>
                        </div>
                        <p v-if="form.errors.variants" :class="errCls">{{ form.errors.variants }}</p>
                    </div>
                </template>

                <!-- 4. المخزون -->
                <template #stock>
                    <div class="max-w-3xl space-y-3">
                        <label class="inline-flex items-center gap-2 text-xs font-bold text-k-700">
                            <input v-model="form.track_inventory" type="checkbox" class="rounded border-k-300 text-c-600" />
                            <span>تفعيل تتبع المخزون وتنبيهات انخفاض الكمية</span>
                        </label>

                        <div :class="['space-y-2', !form.track_inventory && 'pointer-events-none opacity-50']">
                            <div class="hidden grid-cols-12 gap-2 px-1 text-[14px] font-bold text-k-500 sm:grid">
                                <span class="col-span-6">المتغير</span>
                                <span class="col-span-3">الكمية بالمخزون</span>
                                <span class="col-span-3">حد التنبيه</span>
                            </div>
                            <div
                                v-for="(variant, idx) in form.variants"
                                :key="idx"
                                class="grid grid-cols-2 items-center gap-2 rounded-md border border-k-200 bg-k-50 p-2 sm:grid-cols-12"
                            >
                                <div class="col-span-2 min-w-0 sm:col-span-6">
                                    <div class="truncate text-xs font-bold text-k-800">{{ variant.title || 'متغير بدون اسم' }}</div>
                                    <div class="truncate font-mono text-[14px] text-k-500" dir="ltr">{{ variant.sku }}</div>
                                </div>
                                <input v-model.number="variant.stock" type="number" min="0" required aria-label="الكمية بالمخزون" :class="[inputCls, 'sm:col-span-3']" />
                                <input v-model.number="variant.low_stock_threshold" type="number" min="0" aria-label="حد التنبيه" :class="[inputCls, 'sm:col-span-3']" />
                                <div class="col-span-full text-[14px] text-m-600 empty:hidden">
                                    <span v-if="form.errors[`variants.${idx}.stock` as keyof typeof form.errors]" class="me-3">
                                        {{ form.errors[`variants.${idx}.stock` as keyof typeof form.errors] }}
                                    </span>
                                    <span v-if="form.errors[`variants.${idx}.low_stock_threshold` as keyof typeof form.errors]">
                                        {{ form.errors[`variants.${idx}.low_stock_threshold` as keyof typeof form.errors] }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- 5. الصور -->
                <template #images>
                    <div class="max-w-3xl space-y-3">
                        <div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <label :class="[labelCls, 'mb-0']">روابط الصور</label>
                                <button type="button" class="text-xs font-bold text-c-600 hover:underline" @click="addImageUrl">+ رابط آخر</button>
                            </div>
                            <input
                                v-for="(_, idx) in form.image_urls"
                                :key="idx"
                                v-model="form.image_urls[idx]"
                                type="text"
                                dir="ltr"
                                placeholder="https://example.com/image.jpg"
                                :class="[inputCls, 'font-mono']"
                            />
                            <p v-if="form.errors.image_urls" :class="errCls">{{ form.errors.image_urls }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">أو رفع صور من جهازك</label>
                            <input
                                type="file"
                                multiple
                                accept="image/*"
                                class="block w-full text-xs text-k-600 file:me-3 file:rounded-md file:border-0 file:bg-k-100 file:px-3 file:py-1.5 file:font-bold file:text-k-700"
                                @change="onFilesSelected"
                            />
                            <p class="mt-1 text-xs text-k-500">الحد الأقصى 5 صور للمنتج (الروابط + المرفوعة).</p>
                            <p v-if="imagesNotice" class="mt-1 text-xs font-bold text-y-800">{{ imagesNotice }}</p>
                            <p v-if="form.errors.uploaded_images" :class="errCls">{{ form.errors.uploaded_images }}</p>
                        </div>
                    </div>
                </template>

                <!-- 6. SEO -->
                <template #seo>
                    <div class="grid max-w-3xl gap-3">
                        <div>
                            <label :class="labelCls">عنوان SEO</label>
                            <input v-model="form.seo_title" type="text" :class="inputCls" />
                            <p v-if="form.errors.seo_title" :class="errCls">{{ form.errors.seo_title }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">وصف SEO</label>
                            <textarea v-model="form.seo_description" rows="3" :class="inputCls"></textarea>
                            <p v-if="form.errors.seo_description" :class="errCls">{{ form.errors.seo_description }}</p>
                        </div>
                    </div>
                </template>

                <template #footer="{ prev, next, isFirst, isLast }">
                    <div class="flex items-center justify-between gap-2">
                        <Link href="/dashboard/products" class="rounded-md border border-k-300 bg-surface px-4 py-1.5 text-xs font-bold text-k-700">إلغاء</Link>
                        <div class="flex items-center gap-2">
                            <button v-if="!isFirst" type="button" class="rounded-md border border-k-300 bg-surface px-4 py-1.5 text-xs font-bold text-k-700 hover:bg-k-100" @click="prev">
                                → السابق
                            </button>
                            <button v-if="!isLast" type="button" class="rounded-md bg-kd-800 px-4 py-1.5 text-xs font-bold text-white hover:bg-kd-900" @click="next">
                                التالي ←
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="rounded-md bg-c-500 px-5 py-1.5 text-xs font-bold text-white shadow-sm hover:bg-c-600 disabled:opacity-50"
                            >
                                {{ form.processing ? 'جاري الحفظ...' : isEdit ? 'حفظ وبث التحديثات' : 'نشر وحفظ المنتج' }}
                            </button>
                        </div>
                    </div>
                </template>
            </Tabs>
        </form>
    </DashboardLayout>
</template>
