<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import type { AppPageProps } from '@/types';

const page = usePage<AppPageProps>();
const tenant = computed(() => page.props.tenant);

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit() {
    form.post('/login');
}
</script>

<template>
    <Head :title="`تسجيل الدخول — ${tenant?.name || ''}`" />
    <ThemeToggle floating />

    <div class="min-h-screen flex items-center justify-center bg-k-100 p-4">
        <div class="w-full max-w-md bg-surface rounded-3xl shadow-xl border border-k-200 p-8">
            <div class="text-center mb-6">
                <h1 class="text-2xl font-extrabold text-k-900">{{ tenant?.name }}</h1>
                <p class="text-xs text-k-500 mt-1">تسجيل الدخول إلى لوحة المتجر أو حسابك</p>
            </div>

            <form @submit.prevent="submit" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-k-700 mb-1">البريد الإلكتروني</label>
                    <input
                        v-model="form.email"
                        type="email"
                        required
                        dir="ltr"
                        class="w-full rounded-xl border border-k-300 px-3.5 py-2.5 text-sm focus:border-c-600 focus:outline-none"
                    />
                    <p v-if="form.errors.email" class="text-xs text-m-600 mt-1">{{ form.errors.email }}</p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-k-700 mb-1">كلمة المرور</label>
                    <input
                        v-model="form.password"
                        type="password"
                        required
                        class="w-full rounded-xl border border-k-300 px-3.5 py-2.5 text-sm focus:border-c-600 focus:outline-none"
                    />
                    <p v-if="form.errors.password" class="text-xs text-m-600 mt-1">{{ form.errors.password }}</p>
                </div>

                <label class="flex items-center gap-2 text-xs text-k-600">
                    <input v-model="form.remember" type="checkbox" class="rounded border-k-300 text-c-600" />
                    <span>تذكرني</span>
                </label>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-xl bg-c-600 hover:bg-c-700 disabled:opacity-50 text-white font-bold py-2.5 text-sm transition"
                >
                    {{ form.processing ? 'جاري الدخول...' : 'تسجيل الدخول' }}
                </button>
            </form>

            <div class="mt-6 flex items-center justify-between">
                <Link href="/register" class="text-xs font-bold text-c-600 hover:underline">إنشاء حساب عميل جديد</Link>
                <Link href="/" class="text-xs text-k-500 hover:text-c-600 font-medium">
                    ← العودة إلى واجهة المتجر
                </Link>
            </div>
        </div>
    </div>
</template>
