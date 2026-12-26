<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import type { AppPageProps } from '@/types';

const props = defineProps<{ email?: string }>();
const page = usePage<AppPageProps>();
const tenant = computed(() => page.props.tenant);
const flash = computed(() => page.props.flash);

const form = useForm({
    email: props.email || '',
});

function submit() {
    form.post('/forgot-password');
}
</script>

<template>
    <Head :title="`نسيت كلمة السر — ${tenant?.name || ''}`" />
    <ThemeToggle floating />

    <div class="min-h-screen flex items-center justify-center bg-k-100 p-4">
        <div class="w-full max-w-md bg-surface rounded-3xl shadow-xl border border-k-200 p-8">
            <div class="text-center mb-6">
                <h1 class="text-2xl font-extrabold text-k-900">{{ tenant?.name }}</h1>
                <p class="text-xs text-k-500 mt-1">أدخل بريدك وسنرسل لك رابط إعادة تعيين كلمة المرور</p>
            </div>

            <p
                v-if="flash?.success"
                class="mb-4 rounded-xl border border-c-200 bg-c-50 px-3 py-2 text-xs font-bold text-c-800"
            >
                {{ flash.success }}
            </p>

            <form @submit.prevent="submit" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-k-700 mb-1">البريد الإلكتروني</label>
                    <input
                        v-model="form.email"
                        type="email"
                        required
                        dir="ltr"
                        autocomplete="username"
                        class="w-full rounded-xl border border-k-300 px-3.5 py-2.5 text-sm focus:border-c-600 focus:outline-none"
                    />
                    <p v-if="form.errors.email" class="text-xs text-m-600 mt-1">{{ form.errors.email }}</p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-xl bg-c-600 hover:bg-c-700 disabled:opacity-50 text-white font-bold py-2.5 text-sm transition"
                >
                    {{ form.processing ? 'جاري الإرسال...' : 'إرسال رابط إعادة التعيين' }}
                </button>
            </form>

            <div class="mt-6 text-center">
                <Link href="/login" class="text-xs font-bold text-c-600 hover:underline">العودة لتسجيل الدخول</Link>
            </div>
        </div>
    </div>
</template>
