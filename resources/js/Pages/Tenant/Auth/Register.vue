<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Tabs, { type TabItem } from '@/Components/Tabs.vue';
import { countErrors, firstTabWithErrors, revealFirstInvalid, type ErrorMatcher } from '@/composables/useTabbedForm';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import type { AppPageProps } from '@/types';

const page = usePage<AppPageProps>();
const tenant = computed(() => page.props.tenant);

const form = useForm({
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
});

const tabDefs: { key: string; label: string; matchers: ErrorMatcher[] }[] = [
    { key: 'account', label: 'بياناتك', matchers: ['name', 'email', 'phone'] },
    { key: 'security', label: 'كلمة المرور', matchers: ['password', 'password_confirmation'] },
];
const tab = ref('account');
const formEl = ref<HTMLFormElement | null>(null);
const tabs = computed<TabItem[]>(() => tabDefs.map((t) => ({ key: t.key, label: t.label, errors: countErrors(form.errors, t.matchers) })));

watch(
    () => form.errors,
    (errors) => {
        const key = firstTabWithErrors(errors, tabDefs);
        if (key) tab.value = key;
    },
);

async function submit() {
    if (await revealFirstInvalid(formEl.value, (key) => (tab.value = key))) return;
    form.post('/register', { onFinish: () => form.reset('password', 'password_confirmation') });
}

const inputCls = 'w-full rounded-lg border border-k-300 bg-surface px-3 py-2 text-sm focus:border-c-500 focus:outline-none';
const labelCls = 'mb-1 block text-xs font-bold text-k-700';
const errCls = 'mt-1 text-xs text-m-600';
</script>

<template>
    <Head :title="`حساب جديد — ${tenant?.name || ''}`" />
    <ThemeToggle floating />

    <div class="flex min-h-screen items-center justify-center bg-k-100 p-4">
        <div class="w-full max-w-md overflow-hidden rounded-3xl border border-k-200 bg-surface shadow-xl">
            <div class="px-8 pt-7 pb-4 text-center">
                <h1 class="text-2xl font-extrabold text-k-900">{{ tenant?.name }}</h1>
                <p class="mt-1 text-xs text-k-500">أنشئ حسابك لمتابعة طلباتك وحفظ سلتك</p>
            </div>

            <form ref="formEl" novalidate class="border-t border-k-200" @submit.prevent="submit">
                <Tabs v-model="tab" :tabs="tabs">
                    <template #account>
                        <div class="space-y-3">
                            <div>
                                <label :class="labelCls">الاسم</label>
                                <input v-model="form.name" type="text" required autocomplete="name" :class="inputCls" />
                                <p v-if="form.errors.name" :class="errCls">{{ form.errors.name }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">البريد الإلكتروني</label>
                                <input v-model="form.email" type="email" required dir="ltr" autocomplete="email" :class="inputCls" />
                                <p v-if="form.errors.email" :class="errCls">{{ form.errors.email }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">الهاتف (اختياري)</label>
                                <input v-model="form.phone" type="tel" dir="ltr" autocomplete="tel" :class="inputCls" />
                                <p v-if="form.errors.phone" :class="errCls">{{ form.errors.phone }}</p>
                            </div>
                        </div>
                    </template>
                    <template #security>
                        <div class="space-y-3">
                            <div>
                                <label :class="labelCls">كلمة المرور</label>
                                <input v-model="form.password" type="password" required minlength="8" autocomplete="new-password" :class="inputCls" />
                                <p v-if="form.errors.password" :class="errCls">{{ form.errors.password }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">تأكيد كلمة المرور</label>
                                <input v-model="form.password_confirmation" type="password" required minlength="8" autocomplete="new-password" :class="inputCls" />
                            </div>
                        </div>
                    </template>
                    <template #footer="{ prev, next, isFirst, isLast }">
                        <div class="flex items-center justify-between gap-2">
                            <button v-if="!isFirst" type="button" class="rounded-lg border border-k-300 bg-surface px-4 py-2 text-xs font-bold text-k-700" @click="prev">→ السابق</button>
                            <Link v-else href="/login" class="text-xs font-bold text-c-600 hover:underline">لدي حساب بالفعل</Link>
                            <button v-if="!isLast" type="button" class="rounded-lg bg-kd-800 px-5 py-2 text-xs font-bold text-white" @click="next">التالي ←</button>
                            <button v-else type="submit" :disabled="form.processing" class="rounded-lg bg-c-500 px-5 py-2 text-xs font-bold text-white hover:bg-c-600 disabled:opacity-50">
                                {{ form.processing ? 'جاري الإنشاء...' : 'إنشاء الحساب' }}
                            </button>
                        </div>
                    </template>
                </Tabs>
            </form>
        </div>
    </div>
</template>
