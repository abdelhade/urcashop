<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import PasswordInput from '@/Components/PasswordInput.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import type { AppPageProps } from '@/types';

const props = defineProps<{ token: string; email?: string }>();
const page = usePage<AppPageProps>();
const tenant = computed(() => page.props.tenant);

const form = useForm({
    token: props.token,
    email: props.email || '',
    password: '',
    password_confirmation: '',
});

function submit() {
    form.post('/reset-password', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head :title="`تعيين كلمة مرور جديدة — ${tenant?.name || ''}`" />
    <ThemeToggle floating />

    <div class="min-h-screen flex items-center justify-center bg-k-100 p-4">
        <div class="w-full max-w-md bg-surface rounded-3xl shadow-xl border border-k-200 p-8">
            <div class="text-center mb-6">
                <h1 class="text-2xl font-extrabold text-k-900">{{ tenant?.name }}</h1>
                <p class="text-xs text-k-500 mt-1">اختر كلمة مرور جديدة لحسابك</p>
            </div>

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

                <div>
                    <label class="block text-xs font-bold text-k-700 mb-1">كلمة المرور الجديدة</label>
                    <PasswordInput v-model="form.password" required :minlength="8" autocomplete="new-password" />
                    <p v-if="form.errors.password" class="text-xs text-m-600 mt-1">{{ form.errors.password }}</p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-k-700 mb-1">تأكيد كلمة المرور</label>
                    <PasswordInput
                        v-model="form.password_confirmation"
                        required
                        :minlength="8"
                        autocomplete="new-password"
                    />
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-xl bg-c-600 hover:bg-c-700 disabled:opacity-50 text-white font-bold py-2.5 text-sm transition"
                >
                    {{ form.processing ? 'جاري الحفظ...' : 'حفظ كلمة المرور' }}
                </button>
            </form>

            <div class="mt-6 text-center">
                <Link href="/login" class="text-xs font-bold text-c-600 hover:underline">العودة لتسجيل الدخول</Link>
            </div>
        </div>
    </div>
</template>
