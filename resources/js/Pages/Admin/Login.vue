<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import ThemeToggle from '@/Components/ThemeToggle.vue';

const form = useForm({ email: '', password: '' });

function submit() {
    form.post('/admin/login', { onFinish: () => form.reset('password') });
}

const inputCls = 'w-full rounded-lg border border-k-300 bg-surface px-3 py-2 text-sm focus:border-c-500 focus:outline-none';
</script>

<template>
    <Head title="دخول مدير المنصة" />
    <ThemeToggle floating />

    <div class="flex min-h-screen items-center justify-center bg-kd-900 p-4">
        <div class="w-full max-w-sm overflow-hidden rounded-2xl bg-surface shadow-2xl">
            <div class="flex h-1">
                <span class="flex-1 bg-c-500"></span>
                <span class="flex-1 bg-m-500"></span>
                <span class="flex-1 bg-y-500"></span>
                <span class="flex-1 bg-k-400"></span>
            </div>
            <form class="space-y-3 p-7" @submit.prevent="submit">
                <div class="text-center">
                    <img src="/images/logo.jpg" alt="UrcaShop" class="mx-auto mb-3 h-16 w-16 rounded-2xl object-cover shadow-md" />
                    <h1 class="text-xl font-extrabold text-k-900">UrcaShop</h1>
                    <p class="mt-1 text-xs text-k-500">لوحة مدير المنصة — للمصرح لهم فقط</p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-k-700">البريد الإلكتروني</label>
                    <input v-model="form.email" type="email" required dir="ltr" autocomplete="username" :class="inputCls" />
                    <p v-if="form.errors.email" class="mt-1 text-xs text-m-600">{{ form.errors.email }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-k-700">كلمة المرور</label>
                    <input v-model="form.password" type="password" required autocomplete="current-password" :class="inputCls" />
                    <p v-if="form.errors.password" class="mt-1 text-xs text-m-600">{{ form.errors.password }}</p>
                </div>
                <button type="submit" :disabled="form.processing" class="w-full rounded-lg bg-c-500 py-2.5 text-sm font-bold text-white hover:bg-c-600 disabled:opacity-50">
                    {{ form.processing ? 'جاري الدخول...' : 'دخول' }}
                </button>
            </form>
        </div>
    </div>
</template>
