<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import StorefrontLayout from '@/Layouts/StorefrontLayout.vue';

export interface CartLine {
    id: number;
    variant_id: number;
    product_name: string;
    product_slug: string;
    variant_title: string;
    sku: string;
    image: string | null;
    unit_price: string;
    quantity: number;
    line_total: string;
    max_quantity: number;
}

const props = defineProps<{
    storeSettings: { store_name: string; tagline: string | null; primary_color: string; contact_phone: string | null; contact_email: string | null; currency: string };
    cart: { items: CartLine[]; count: number; subtotal: string };
    notices: string[];
}>();

const busy = ref<number | null>(null);
const error = ref<string | null>(null);

function setQuantity(line: CartLine, quantity: number) {
    const q = Math.max(0, Math.min(quantity, line.max_quantity));
    if (q === line.quantity) return;

    error.value = null;
    router.patch(`/cart/items/${line.id}`, { quantity: q }, {
        preserveScroll: true,
        onStart: () => (busy.value = line.id),
        onFinish: () => (busy.value = null),
        onError: (e) => (error.value = e.quantity || 'تعذر تحديث الكمية.'),
    });
}

function remove(line: CartLine) {
    router.delete(`/cart/items/${line.id}`, {
        preserveScroll: true,
        onStart: () => (busy.value = line.id),
        onFinish: () => (busy.value = null),
    });
}

const isDefault = (title: string) => ['', 'افتراضي', 'Default'].includes(title);
</script>

<template>
    <Head :title="`السلة — ${props.storeSettings.store_name}`" />

    <StorefrontLayout :store-settings="storeSettings">
        <h1 class="mb-4 text-xl font-extrabold text-k-900">سلة المشتريات</h1>

        <div v-if="notices.length" class="mb-4 space-y-1 rounded-xl border border-(color:--color-y-300) bg-y-50 px-4 py-3 text-xs font-semibold text-y-900">
            <p class="font-extrabold">تم تحديث سلتك بناءً على الأسعار والمخزون الحالي:</p>
            <p v-for="(n, i) in notices" :key="i">• {{ n }}</p>
        </div>
        <p v-if="error" class="mb-4 rounded-xl border border-m-200 bg-m-50 px-4 py-2.5 text-xs font-bold text-m-700">{{ error }}</p>

        <div v-if="!cart.items.length" class="rounded-2xl border border-k-200 bg-surface p-10 text-center">
            <p class="text-sm font-semibold text-k-500">سلتك فارغة.</p>
            <Link href="/" class="mt-3 inline-block rounded-xl bg-kd-900 px-5 py-2 text-xs font-bold text-white">تصفح المنتجات</Link>
        </div>

        <div v-else class="grid items-start gap-5 lg:grid-cols-12">
            <div class="divide-y divide-k-100 overflow-hidden rounded-2xl border border-k-200 bg-surface lg:col-span-8">
                <div v-for="line in cart.items" :key="line.id" :class="['flex items-center gap-3 p-3 transition', busy === line.id && 'opacity-50']">
                    <Link :href="`/products/${line.product_slug}`" class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-k-100 text-[12px] text-k-400">
                        <img v-if="line.image" :src="line.image" :alt="line.product_name" class="size-full object-contain" />
                        <span v-else>صورة</span>
                    </Link>

                    <div class="min-w-0 flex-1">
                        <Link :href="`/products/${line.product_slug}`" class="block truncate text-sm font-bold text-k-900 hover:text-c-700">{{ line.product_name }}</Link>
                        <div class="text-[13px] text-k-500">
                            <template v-if="!isDefault(line.variant_title)">{{ line.variant_title }} · </template>
                            <span class="font-mono">{{ line.sku }}</span>
                        </div>
                        <div class="mt-0.5 text-xs font-semibold text-k-700">{{ line.unit_price }} {{ storeSettings.currency }}</div>
                    </div>

                    <div class="flex items-center overflow-hidden rounded-xl border border-k-300" dir="ltr">
                        <button type="button" class="px-2.5 py-1.5 font-bold text-k-600 hover:bg-k-100" :disabled="busy !== null" @click="setQuantity(line, line.quantity - 1)">−</button>
                        <span class="w-8 text-center text-sm font-bold tabular-nums">{{ line.quantity }}</span>
                        <button
                            type="button"
                            class="px-2.5 py-1.5 font-bold text-k-600 hover:bg-k-100 disabled:opacity-30"
                            :disabled="busy !== null || line.quantity >= line.max_quantity"
                            @click="setQuantity(line, line.quantity + 1)"
                        >
                            +
                        </button>
                    </div>

                    <div class="w-24 text-end text-sm font-extrabold tabular-nums text-k-900">{{ line.line_total }}</div>

                    <button type="button" class="rounded-lg px-2 py-1 text-xs font-bold text-m-600 hover:bg-m-50" title="حذف" @click="remove(line)">×</button>
                </div>
            </div>

            <aside class="space-y-3 rounded-2xl border border-k-200 bg-surface p-4 lg:col-span-4">
                <h2 class="text-sm font-extrabold text-k-900">ملخص السلة</h2>
                <div class="flex justify-between text-xs text-k-600">
                    <span>عدد القطع</span>
                    <span class="font-bold">{{ cart.count }}</span>
                </div>
                <div class="flex justify-between border-t border-k-100 pt-3 text-sm font-extrabold text-k-900">
                    <span>الإجمالي الفرعي</span>
                    <span>{{ cart.subtotal }} {{ storeSettings.currency }}</span>
                </div>
                <p class="text-[13px] text-k-400">تكلفة الشحن تُحسب في صفحة الدفع حسب منطقتك.</p>
                <Link
                    href="/checkout"
                    class="block rounded-xl py-3 text-center text-sm font-extrabold text-white shadow-md"
                    :style="{ backgroundColor: storeSettings.primary_color || '#00aeef' }"
                >
                    إتمام الطلب
                </Link>
                <Link href="/" class="block text-center text-xs font-semibold text-k-500 hover:text-k-800">← متابعة التسوق</Link>
            </aside>
        </div>
    </StorefrontLayout>
</template>
