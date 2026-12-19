<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import { computed } from 'vue';

const props = defineProps<{
    storeName: string;
    status: string;
    reason?: string | null;
}>();

const message = computed(() => {
    if (props.status === 'cancelled') {
        return 'تم إلغاء اشتراك هذا المتجر. إذا كنت صاحب المتجر يمكنك التواصل مع دعم المنصة لاستعادته خلال 30 يومًا من الإلغاء.';
    }
    if (props.reason === 'unpaid_invoice') {
        return 'المتجر متوقف مؤقتًا لوجود فاتورة اشتراك متأخرة. إذا كنت صاحب المتجر يرجى سداد الفاتورة أو التواصل مع دعم المنصة، وسيعود المتجر للعمل فور تسجيل السداد.';
    }

    return 'هذا المتجر متوقف مؤقتًا. إذا كنت صاحب المتجر يرجى التواصل مع دعم المنصة.';
});
</script>

<template>
    <Head title="المتجر غير متاح حاليًا" />
    <ThemeToggle floating />

    <div class="flex min-h-screen items-center justify-center bg-k-100 p-6 text-center">
        <div class="max-w-md space-y-3 rounded-3xl border border-k-200 bg-surface p-8 shadow-lg">
            <div class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-y-100 text-xl font-bold text-y-700">!</div>
            <h1 class="text-xl font-extrabold text-k-900">متجر "{{ storeName }}" غير متاح حاليًا</h1>
            <p class="text-sm text-k-600">{{ message }}</p>
        </div>
    </div>
</template>
