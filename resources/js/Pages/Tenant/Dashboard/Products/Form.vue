<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { revealFirstInvalid } from '@/composables/useTabbedForm';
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
    status: props.product?.status ?? 'draft',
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

const formEl = ref<HTMLFormElement | null>(null);
const bodyEl = ref<HTMLElement | null>(null);
const saveMode = ref<'save' | 'publish'>('save');

/** Scrolls the form body to a section, so a long form never hides what needs fixing. */
async function scrollToSection(key: string) {
    await nextTick();

    const body = bodyEl.value;
    const target = body?.querySelector<HTMLElement>(`#sec-${key}`);

    if (body && target) {
        const top = target.getBoundingClientRect().top - body.getBoundingClientRect().top + body.scrollTop - 12;
        body.scrollTo({ top, behavior: 'smooth' });
    }
}

watch(
    () => form.errors,
    async (errors) => {
        const firstKey = Object.keys(errors)[0];
        if (!firstKey) return;

        await nextTick();
        const field = formEl.value?.querySelector<HTMLElement>('.text-m-600, [aria-invalid="true"]');
        field?.scrollIntoView({ behavior: 'smooth', block: 'center' });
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

function removeImageUrl(index: number) {
    form.image_urls.splice(index, 1);
    if (!form.image_urls.length) form.image_urls.push('');
    form.clearErrors('image_urls');
}

// ---------- images: validation + live preview ----------
const MAX_IMAGES = 5;
const MAX_FILE_MB = 4;
const MAX_TOTAL_MB = 10;
const ALLOWED_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];
const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];

interface PendingImage {
    id: number;
    file: File;
    preview: string;
}

const pending = ref<PendingImage[]>([]);
const fileProblems = ref<string[]>([]);
const saveProblem = ref('');
/** True when the save problem concerns the pictures, so it is shown inside that section. */
const imageProblem = ref(false);
const broken = ref<Record<string, boolean>>({});
const fileInput = ref<HTMLInputElement | null>(null);
let pendingSeq = 0;

const err = (key: string) => (form.errors as Record<string, string | undefined>)[key];
const urlsCount = computed(() => form.image_urls.filter((u) => u && u.trim() !== '').length);
const remainingSlots = computed(() => Math.max(0, MAX_IMAGES - urlsCount.value - pending.value.length));
const knownUrls = computed(() => new Map((props.product?.images ?? []).map((i) => [i.path, i.url])));
const isRemote = (v: string) => /^https?:\/\/\S+$/i.test(v);

/** Where a saved path or typed link can be previewed from, or null when it can't be. */
function previewSrc(value: string | null | undefined): string | null {
    const v = (value ?? '').trim();
    if (!v) return null;

    return knownUrls.value.get(v) ?? (isRemote(v) ? v : null);
}

function urlProblem(value: string | null | undefined): string | null {
    const v = (value ?? '').trim();
    if (!v) return null;

    const src = previewSrc(v);
    if (!src) return 'الرابط غير صالح، يجب أن يبدأ بـ https:// أو http://';
    if (broken.value[src]) return 'تعذر تحميل الصورة من هذا الرابط، تأكد من صحته ومن أنه يشير إلى صورة.';

    return null;
}

const mb = (bytes: number) => (bytes / 1024 / 1024).toFixed(1);

function fileProblem(file: File): string | null {
    const ext = file.name.split('.').pop()?.toLowerCase() ?? '';

    if (!ALLOWED_EXT.includes(ext) && !ALLOWED_TYPES.includes(file.type)) {
        return `«${file.name}»: الصيغة غير مدعومة. المسموح: JPG وPNG وWEBP وGIF وAVIF.`;
    }

    if (file.size === 0) return `«${file.name}»: الملف فارغ.`;

    if (file.size > MAX_FILE_MB * 1024 * 1024) {
        return `«${file.name}»: حجمه ${mb(file.size)} ميجابايت، والحد الأقصى ${MAX_FILE_MB} ميجابايت للصورة.`;
    }

    return null;
}

function syncFiles() {
    form.uploaded_images = pending.value.map((p) => p.file);
    form.clearErrors('uploaded_images');
}

function onFilesSelected(event: Event) {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    const problems: string[] = [];
    let slots = remainingSlots.value;

    for (const file of files) {
        const problem = fileProblem(file);

        if (problem) {
            problems.push(problem);
        } else if (pending.value.some((p) => p.file.name === file.name && p.file.size === file.size && p.file.lastModified === file.lastModified)) {
            problems.push(`«${file.name}»: تمت إضافته من قبل.`);
        } else if (slots <= 0) {
            problems.push(`«${file.name}»: لم يُضف، الحد الأقصى ${MAX_IMAGES} صور للمنتج (الروابط + المرفوعة).`);
        } else {
            pending.value.push({ id: ++pendingSeq, file, preview: URL.createObjectURL(file) });
            slots--;
        }
    }

    fileProblems.value = problems;
    input.value = '';
    syncFiles();
}

function dropPending(id: number, problem?: string) {
    const item = pending.value.find((p) => p.id === id);
    if (!item) return;

    URL.revokeObjectURL(item.preview);
    pending.value = pending.value.filter((p) => p.id !== id);
    if (problem) fileProblems.value = [...fileProblems.value, problem.replace('{name}', item.file.name)];
    syncFiles();
}

onBeforeUnmount(() => pending.value.forEach((p) => URL.revokeObjectURL(p.preview)));

function imageProblemBeforeSave(): string | null {
    for (const [i, value] of form.image_urls.entries()) {
        const problem = urlProblem(value);
        if (problem) return `الصورة بالرابط رقم ${i + 1}: ${problem}`;
    }

    const total = pending.value.reduce((sum, p) => sum + p.file.size, 0);
    if (total > MAX_TOTAL_MB * 1024 * 1024) {
        return `حجم الصور المرفوعة معًا ${mb(total)} ميجابايت، والحد الأقصى ${MAX_TOTAL_MB} ميجابايت في المرة الواحدة. احذف بعضها أو ارفعها على مرتين.`;
    }

    if (urlsCount.value + pending.value.length > MAX_IMAGES) {
        return `الحد الأقصى ${MAX_IMAGES} صور للمنتج (الروابط + المرفوعة).`;
    }

    return null;
}

async function submit(mode: 'save' | 'publish' = 'save') {
    saveProblem.value = '';
    imageProblem.value = false;
    saveMode.value = mode;

    // Every section is visible, so the browser can focus the invalid field itself.
    if (await revealFirstInvalid(formEl.value, () => {})) {
        return;
    }

    const problem = imageProblemBeforeSave();
    if (problem) {
        saveProblem.value = problem;
        imageProblem.value = true;
        void scrollToSection('images');
        return;
    }

    if (mode === 'publish') {
        form.status = 'active';
    } else if (!isEdit.value) {
        form.status = 'draft';
    }

    const buildPayload = () => ({
        ...form.data(),
        status: form.status,
        category_id: form.category_id === '' ? null : form.category_id,
        variants: form.variants.map((v) => ({
            ...v,
            compare_at_price: v.compare_at_price === '' ? null : v.compare_at_price,
        })),
        image_urls: form.image_urls.filter((u) => u && u.trim() !== ''),
    });

    const options = {
        forceFormData: true,
        onHttpException: (response: { status: number }) => {
            saveProblem.value =
                response.status === 413
                    ? 'حجم الصور المرفوعة أكبر من المسموح على الخادم. قلّل عدد الصور أو حجمها وحاول مجددًا.'
                    : `تعذر حفظ المنتج بسبب خطأ في الخادم (رمز ${response.status}). حاول مرة أخرى.`;
            imageProblem.value = pending.value.length > 0;
            if (imageProblem.value) void scrollToSection('images');

            return false;
        },
        onNetworkError: () => {
            saveProblem.value = 'تعذر الاتصال بالخادم. تأكد من اتصالك بالإنترنت وحاول مرة أخرى.';

            return false;
        },
    };

    if (isEdit.value && props.product) {
        form.transform(buildPayload).post(`/dashboard/products/${props.product.id}`, options);
    } else {
        form.transform(buildPayload).post('/dashboard/products', options);
    }
}

const inputCls = 'w-full rounded-md border border-k-300 bg-surface px-2.5 py-1.5 text-xs focus:border-c-500 focus:outline-none';
const labelCls = 'mb-1 block text-xs font-bold text-k-700';
const errCls = 'mt-0.5 text-[14px] text-m-600';
const sectionCls = 'rounded-lg border border-k-200 bg-surface p-4';
const sectionTitleCls = 'mb-3 text-sm font-extrabold text-k-900';
</script>

<template>
    <Head :title="isEdit ? 'تعديل منتج' : 'منتج جديد'" />

    <DashboardLayout>
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-base font-extrabold text-k-900">
                    {{ isEdit ? `تعديل: ${product?.name}` : 'إضافة منتج جديد' }}
                </h1>            </div>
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
            @submit.prevent="submit('save')"
        >
            <div ref="bodyEl" class="min-h-0 flex-1 overflow-y-auto p-4">
                <div class="grid items-start gap-4 lg:grid-cols-3">
                    <div class="space-y-4 lg:col-span-2">
                <!-- 1. المعلومات -->
                <section id="sec-info" :class="sectionCls">
                    <h2 :class="sectionTitleCls">المعلومات</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label :class="labelCls">اسم المنتج</label>
                            <input v-model="form.name" type="text" required placeholder="قميص قطن مصري فاخر" :class="inputCls" />
                            <p v-if="form.errors.name" :class="errCls">{{ form.errors.name }}</p>
                        </div>
                        <div class="sm:col-span-2">
                            <label :class="labelCls">الرابط المختصر (Slug - اختياري)</label>
                            <input v-model="form.slug" type="text" dir="ltr" placeholder="egyptian-cotton-shirt" :class="[inputCls, 'font-mono']" />
                            <p v-if="form.errors.slug" :class="errCls">{{ form.errors.slug }}</p>
                        </div>
                    </div>
                </section>

                <!-- 2. الوصف -->
                <section id="sec-details" :class="sectionCls">
                    <h2 :class="sectionTitleCls">الوصف</h2>
                    <div class="grid gap-3">
                        <div>
                            <label :class="labelCls">وصف المنتج</label>
                            <textarea v-model="form.description" rows="6" placeholder="اكتب مواصفات ومميزات المنتج..." :class="inputCls"></textarea>
                            <p v-if="form.errors.description" :class="errCls">{{ form.errors.description }}</p>
                        </div>
                    </div>
                </section>

                <!-- 3. المتغيرات والأسعار -->
                <section id="sec-variants" :class="sectionCls">
                    <h2 :class="sectionTitleCls">المتغيرات والأسعار</h2>
                    <div class="space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-k-500">الأسعار بعملة المتجر ({{ currency }})</span>
                            <button type="button" class="shrink-0 rounded-md bg-c-50 px-3 py-1 text-xs font-bold text-c-700 hover:bg-c-100" @click="addVariant">
                                + متغير
                            </button>
                        </div>

                        <div class="hidden grid-cols-12 gap-2 px-1 text-[14px] font-bold text-k-500 xl:grid">
                            <span class="col-span-3">اسم المتغير</span>
                            <span class="col-span-3">رمز SKU</span>
                            <span class="col-span-3">السعر ({{ currency }})</span>
                            <span class="col-span-2">سعر قبل الخصم</span>
                        </div>

                        <div
                            v-for="(variant, idx) in form.variants"
                            :key="idx"
                            class="grid grid-cols-2 gap-2 rounded-md border border-k-200 bg-k-50 p-2 xl:grid-cols-12 xl:items-center"
                        >
                            <input v-model="variant.title" type="text" required placeholder="أبيض / L" aria-label="اسم المتغير" :class="[inputCls, 'xl:col-span-3']" />
                            <input v-model="variant.sku" type="text" required dir="ltr" aria-label="رمز SKU" :class="[inputCls, 'font-mono xl:col-span-3']" />
                            <input v-model="variant.price" type="number" step="0.01" min="0" required placeholder="السعر" aria-label="السعر" :class="[inputCls, 'xl:col-span-3']" />
                            <input v-model="variant.compare_at_price" type="number" step="0.01" min="0" placeholder="قبل الخصم" aria-label="سعر قبل الخصم" :class="[inputCls, 'xl:col-span-2']" />
                            <button
                                v-if="form.variants.length > 1"
                                type="button"
                                class="rounded-md bg-m-100 px-2 py-1.5 text-xs font-bold text-m-700 hover:bg-m-200 xl:col-span-1"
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
                </section>

                <!-- 4. المخزون -->
                <section id="sec-stock" :class="sectionCls">
                    <h2 :class="sectionTitleCls">المخزون</h2>
                    <div class="space-y-3">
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
                </section>

                <!-- 5. الصور -->
                <section id="sec-images" :class="sectionCls">
                    <h2 :class="sectionTitleCls">الصور</h2>
                    <div class="space-y-4">
                        <div v-if="saveProblem && imageProblem" class="rounded-md border border-(color:--color-m-200) bg-m-50 px-3 py-2 text-xs font-bold text-m-700" role="alert">
                            {{ saveProblem }}
                        </div>

                        <div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <label :class="[labelCls, 'mb-0']">الصور الحالية وروابط الصور</label>
                                <button type="button" class="text-xs font-bold text-c-600 hover:underline" @click="addImageUrl">+ رابط آخر</button>
                            </div>

                            <div v-for="(_, idx) in form.image_urls" :key="idx" class="flex items-start gap-2">
                                <div class="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-md border border-k-200 bg-k-100 text-[11px] font-bold text-k-400">
                                    <img
                                        v-if="previewSrc(form.image_urls[idx])"
                                        :src="previewSrc(form.image_urls[idx])!"
                                        alt=""
                                        class="size-full object-contain"
                                        @load="broken[previewSrc(form.image_urls[idx])!] = false"
                                        @error="broken[previewSrc(form.image_urls[idx])!] = true"
                                    />
                                    <span v-else>—</span>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <input
                                        v-model="form.image_urls[idx]"
                                        type="text"
                                        dir="ltr"
                                        placeholder="https://example.com/image.jpg"
                                        :class="[inputCls, 'font-mono', (urlProblem(form.image_urls[idx]) || err(`image_urls.${idx}`)) && '!border-m-500']"
                                    />
                                    <p v-if="urlProblem(form.image_urls[idx]) || err(`image_urls.${idx}`)" :class="errCls">
                                        {{ urlProblem(form.image_urls[idx]) || err(`image_urls.${idx}`) }}
                                    </p>
                                </div>
                                <button
                                    v-if="form.image_urls[idx]?.trim() || form.image_urls.length > 1"
                                    type="button"
                                    class="rounded-md bg-m-100 px-2.5 py-1.5 text-xs font-bold text-m-700 hover:bg-m-200"
                                    title="حذف الصورة"
                                    @click="removeImageUrl(idx)"
                                >
                                    ×
                                </button>
                            </div>
                            <p v-if="form.errors.image_urls" :class="errCls">{{ form.errors.image_urls }}</p>
                        </div>

                        <div class="space-y-2">
                            <label :class="labelCls">أو رفع صور من جهازك</label>
                            <input
                                ref="fileInput"
                                type="file"
                                multiple
                                accept=".jpg,.jpeg,.png,.webp,.gif,.avif,image/jpeg,image/png,image/webp,image/gif,image/avif"
                                class="block w-full text-xs text-k-600 file:me-3 file:rounded-md file:border-0 file:bg-k-100 file:px-3 file:py-1.5 file:font-bold file:text-k-700"
                                @change="onFilesSelected"
                            />
                            <p class="text-xs text-k-500">
                                الصيغ: JPG وPNG وWEBP وGIF وAVIF — حتى {{ MAX_FILE_MB }} ميجابايت للصورة، و{{ MAX_IMAGES }} صور للمنتج (الروابط + المرفوعة). المتبقي: {{ remainingSlots }}.
                            </p>

                            <ul v-if="fileProblems.length" class="space-y-1 rounded-md border border-(color:--color-m-200) bg-m-50 px-3 py-2 text-xs font-bold text-m-700" role="alert">
                                <li v-for="(p, i) in fileProblems" :key="i">{{ p }}</li>
                            </ul>
                            <p v-if="form.errors.uploaded_images" :class="errCls">{{ form.errors.uploaded_images }}</p>

                            <div v-if="pending.length" class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                <div
                                    v-for="(p, i) in pending"
                                    :key="p.id"
                                    class="overflow-hidden rounded-md border bg-k-50"
                                    :class="err(`uploaded_images.${i}`) ? 'border-m-500' : 'border-k-200'"
                                >
                                    <div class="relative aspect-square bg-k-100">
                                        <img
                                            :src="p.preview"
                                            :alt="p.file.name"
                                            class="size-full object-contain"
                                            @error="dropPending(p.id, '«{name}»: الملف تالف أو ليس صورة صالحة، لم يُضف.')"
                                        />
                                        <button
                                            type="button"
                                            class="absolute end-1 top-1 flex size-6 items-center justify-center rounded-full bg-black/60 text-sm font-bold leading-none text-white hover:bg-black/80"
                                            title="إزالة"
                                            @click="dropPending(p.id)"
                                        >
                                            ×
                                        </button>
                                    </div>
                                    <div class="px-2 py-1.5">
                                        <div class="truncate text-[12px] font-bold text-k-700" dir="ltr">{{ p.file.name }}</div>
                                        <div class="text-[12px] text-k-500">{{ mb(p.file.size) }} ميجابايت</div>
                                        <p v-if="err(`uploaded_images.${i}`)" class="mt-0.5 text-[12px] font-bold text-m-600">{{ err(`uploaded_images.${i}`) }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                    </div>

                    <aside class="space-y-4 lg:sticky lg:top-0">
                        <section id="sec-publish" :class="sectionCls">
                            <h2 :class="sectionTitleCls">النشر</h2>
                            <label :class="labelCls">حالة النشر</label>
                            <select v-model="form.status" :class="inputCls">
                                <option value="active">نشط (منشور في المتجر)</option>
                                <option value="draft">مسودة (غير منشور)</option>
                                <option value="archived">مؤرشف</option>
                            </select>
                            <p v-if="form.errors.status" :class="errCls">{{ form.errors.status }}</p>
                            <p class="mt-2 text-[14px] text-k-500">زر نشر وحفظ ينشر المنتج في المتجر. حفظ فقط يبقيه كما هو، ويحفظ المنتج الجديد كمسودة.</p>
                        </section>

                        <section id="sec-category" :class="sectionCls">
                            <h2 :class="sectionTitleCls">التصنيف</h2>
                            <select v-model="form.category_id" :class="inputCls">
                                <option value="">— بدون تصنيف —</option>
                                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                            </select>
                            <p v-if="form.errors.category_id" :class="errCls">{{ form.errors.category_id }}</p>
                        </section>

                        <section id="sec-seo" :class="sectionCls">
                            <h2 :class="sectionTitleCls">SEO</h2>
                            <div class="grid gap-3">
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
                        </section>
                    </aside>
                </div>
            </div>

            <div class="sticky bottom-0 shrink-0 border-t border-k-200 bg-k-50 px-3 py-2">
                <p v-if="saveProblem && !imageProblem" class="mb-2 text-xs font-bold text-m-600" role="alert">{{ saveProblem }}</p>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <Link href="/dashboard/products" class="rounded-md border border-k-300 bg-surface px-4 py-1.5 text-xs font-bold text-k-700">إلغاء</Link>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="rounded-md border border-k-300 bg-surface px-4 py-1.5 text-xs font-bold text-k-800 hover:bg-k-100 disabled:opacity-50"
                        >
                            {{ form.processing && saveMode === 'save' ? 'جاري الحفظ...' : 'حفظ فقط' }}
                        </button>
                        <button
                            type="button"
                            :disabled="form.processing"
                            class="rounded-md bg-c-500 px-5 py-1.5 text-xs font-bold text-white shadow-sm hover:bg-c-600 disabled:opacity-50"
                            @click="submit('publish')"
                        >
                            {{ form.processing && saveMode === 'publish' ? 'جاري النشر...' : isEdit ? 'نشر وحفظ التحديثات' : 'نشر وحفظ' }}
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </DashboardLayout>
</template>
