<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';

const props = defineProps<{
    currencies: Record<string, string>;
    baseDomain: string;
}>();

const form = useForm({
    store_name: '',
    subdomain: '',
    currency: 'EGP',
    owner_name: '',
    email: '',
    password: '',
    password_confirmation: '',
    otp: '',
});

// 0 = welcome, 1 = store, 2 = owner, 3 = password, 4 = otp
const step = ref(0);
const LAST = 4;
const stepTitles = ['', 'المتجر', 'المالك', 'كلمة المرور', 'تأكيد البريد'];
const stepOfField: Record<string, number> = {
    store_name: 1,
    subdomain: 1,
    currency: 1,
    owner_name: 2,
    email: 2,
    password: 3,
    password_confirmation: 3,
    otp: 4,
};

const sending = ref(false);
const notice = ref('');
const devCode = ref<string | null>(null);
const resendIn = ref(0);
let resendTimer: ReturnType<typeof setInterval> | null = null;

const subdomain = ref<{ available: boolean | null; message: string }>({ available: null, message: '' });
let debounce: ReturnType<typeof setTimeout> | null = null;

watch(
    () => form.subdomain,
    (value) => {
        if (debounce) clearTimeout(debounce);
        const cleaned = value.toLowerCase().trim();
        if (!cleaned) {
            subdomain.value = { available: null, message: '' };
            return;
        }
        debounce = setTimeout(async () => {
            try {
                const { data } = await axios.get('/register/check-subdomain', { params: { subdomain: cleaned } });
                subdomain.value = { available: data.available, message: data.message };
            } catch {
                subdomain.value = { available: null, message: '' };
            }
        }, 350);
    },
);

// Server-side errors (from register) send the user back to the step that owns the field.
watch(
    () => form.errors,
    (errors) => {
        const first = Object.keys(errors).find((k) => stepOfField[k]);
        if (first) step.value = stepOfField[first];
    },
);

function startCountdown(seconds: number) {
    resendIn.value = seconds;
    if (resendTimer) clearInterval(resendTimer);
    resendTimer = setInterval(() => {
        resendIn.value -= 1;
        if (resendIn.value <= 0 && resendTimer) {
            clearInterval(resendTimer);
            resendTimer = null;
        }
    }, 1000);
}
onBeforeUnmount(() => resendTimer && clearInterval(resendTimer));

function validateStep(): boolean {
    form.clearErrors();
    if (step.value === 1) {
        if (!form.store_name.trim()) form.setError('store_name', 'اكتب اسم المتجر.');
        if (form.subdomain.trim().length < 3) form.setError('subdomain', 'النطاق من 3 أحرف على الأقل.');
        else if (subdomain.value.available === false) form.setError('subdomain', subdomain.value.message);
    } else if (step.value === 2) {
        if (!form.owner_name.trim()) form.setError('owner_name', 'اكتب اسمك.');
        if (!/^\S+@\S+\.\S+$/.test(form.email.trim())) form.setError('email', 'اكتب بريدًا إلكترونيًا صحيحًا.');
    } else if (step.value === 3) {
        if (form.password.length < 8) form.setError('password', 'كلمة المرور 8 أحرف على الأقل.');
        else if (form.password !== form.password_confirmation) form.setError('password_confirmation', 'التأكيد غير مطابق.');
    } else if (step.value === 4) {
        if (!/^\d{6}$/.test(form.otp)) form.setError('otp', 'الرمز مكوّن من 6 أرقام.');
    }

    return Object.keys(form.errors).length === 0;
}

async function sendOtp(): Promise<boolean> {
    sending.value = true;
    notice.value = '';
    try {
        const { data } = await axios.post('/register/otp', form.data());
        devCode.value = data.dev_code ?? null;
        startCountdown(data.retry_after ?? 60);
        return true;
    } catch (e: any) {
        const res = e.response;
        if (res?.status === 422) {
            const errors = res.data.errors as Record<string, string[]>;
            form.setError(Object.fromEntries(Object.entries(errors).map(([k, v]) => [k, v[0]])) as any);
            return false;
        }
        if (res?.status === 429) {
            // A code was already sent a moment ago; keep going.
            notice.value = res.data?.message ?? '';
            startCountdown(res.data?.retry_after ?? 60);
            return true;
        }
        notice.value = 'تعذر إرسال الرمز، حاول مرة أخرى.';
        return false;
    } finally {
        sending.value = false;
    }
}

async function resend() {
    if (resendIn.value > 0 || sending.value) return;
    form.otp = '';
    form.clearErrors();
    await sendOtp();
}

async function go() {
    if (step.value === 0) {
        step.value = 1;
        return;
    }
    if (!validateStep()) return;

    if (step.value === 3) {
        if (await sendOtp()) step.value = 4;
        return;
    }
    if (step.value === LAST) {
        form.post('/register');
        return;
    }
    step.value += 1;
}

function back() {
    form.clearErrors();
    if (step.value > 0) step.value -= 1;
}

// "حسابي": merchants log in on their own store domain, so ask for the store subdomain first.
const accountOpen = ref(false);
const accountSub = ref('');

function goToAccount() {
    const sub = accountSub.value.toLowerCase().trim();
    if (!sub) return;
    const { protocol, port } = window.location;
    window.location.href = `${protocol}//${sub}.${props.baseDomain}${port ? `:${port}` : ''}/login`;
}

const busy = computed(() => form.processing || sending.value);
const inputCls =
    'w-full rounded-xl border border-k-300 bg-surface px-4 py-3 text-base text-k-900 focus:border-c-500 focus:outline-none';
const labelCls = 'mb-1.5 block text-sm font-bold text-k-700';
const errCls = 'mt-1.5 text-sm text-m-600';

const messages = [
    { n: '01', title: 'اشتراك يتم في دقيقتين' },
    { n: '02', title: 'تصميم موقعك أسهل من الـ AI في 10 دقائق' },
    { n: '03', title: 'حاسب على الطلبات التامة فقط ومتشيلش هم المرتجعات' },
];

function startSignup() {
    accountOpen.value = false;
    step.value = 1;
}

function goHome() {
    if (step.value === 0) return;
    form.clearErrors();
    step.value = 0;
}
</script>

<template>
    <Head title="URCA SHOP — إحدى إصدارات URCA TECH" />

    <div class="relative flex min-h-screen flex-col overflow-hidden bg-k-50 text-k-900">
        <div class="pointer-events-none absolute -top-24 left-1/2 h-80 w-80 -translate-x-1/2 rounded-full bg-c-400/20 blur-3xl"></div>
        <div class="pointer-events-none absolute bottom-0 end-0 h-64 w-64 rounded-full bg-m-400/10 blur-3xl"></div>

        <header class="relative z-10 flex items-center gap-3 px-5 py-5 sm:px-8">
            <button type="button" class="flex items-center gap-3 text-start" @click="goHome">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-c-500 text-lg font-extrabold text-white">U</div>
                <span class="text-lg font-extrabold tracking-tight sm:text-xl">URCA SHOP</span>
            </button>

            <div class="relative ms-auto flex items-center gap-2">
                <ThemeToggle />
                <button
                    v-if="step === 0"
                    type="button"
                    class="hidden rounded-xl bg-c-500 px-4 py-2 text-sm font-bold text-white hover:bg-c-600 sm:inline-flex"
                    @click="startSignup"
                >
                    ابدأ الاشتراك
                </button>
                <button
                    type="button"
                    class="rounded-xl border border-k-300 bg-surface px-4 py-2 text-sm font-bold text-k-700 hover:bg-k-100"
                    @click="accountOpen = !accountOpen"
                >
                    حسابي
                </button>
                <form
                    v-if="accountOpen"
                    class="absolute end-0 top-full z-10 mt-2 w-72 rounded-2xl bg-surface p-4 shadow-2xl"
                    @submit.prevent="goToAccount"
                >
                    <label :class="labelCls">رابط متجرك</label>
                    <div class="flex items-center overflow-hidden rounded-xl border border-k-300 focus-within:border-c-500" dir="ltr">
                        <input v-model="accountSub" type="text" autofocus placeholder="elnoor" class="min-w-0 flex-1 bg-transparent px-3 py-2 text-sm focus:outline-none" />
                        <span class="border-l border-k-300 bg-k-100 px-2 py-2 font-mono text-xs text-k-600">.{{ props.baseDomain }}</span>
                    </div>
                    <button type="submit" class="mt-3 w-full rounded-xl bg-c-500 py-2 text-sm font-bold text-white hover:bg-c-600">
                        تسجيل الدخول
                    </button>
                </form>
            </div>
        </header>

        <main class="relative z-10 flex flex-1 flex-col px-4 pb-10 sm:px-6">
            <!-- 0. landing -->
            <div v-if="step === 0" class="mx-auto flex w-full max-w-3xl flex-1 flex-col justify-center py-8">
                <p class="text-center text-sm font-bold tracking-wide text-c-700 sm:text-base">إحدى إصدارات "URCA TECH"</p>
                <h1 class="mt-4 text-center text-4xl font-extrabold leading-tight sm:text-6xl">
                    أهلا بيك في
                    <span class="mt-1 block whitespace-nowrap sm:mt-0 sm:inline">URCA SHOP</span>
                </h1>

                <ul class="mt-10 space-y-3">
                    <li
                        v-for="item in messages"
                        :key="item.n"
                        class="flex items-center gap-4 rounded-2xl border border-k-200 bg-surface px-5 py-4 shadow-sm sm:px-6 sm:py-5"
                    >
                        <span class="font-mono text-sm font-extrabold text-c-600">{{ item.n }}</span>
                        <p class="text-lg font-extrabold leading-snug text-k-900 sm:text-xl">{{ item.title }}</p>
                    </li>
                </ul>

                <div class="mt-10 flex justify-center">
                    <button
                        type="button"
                        class="rounded-xl bg-c-500 px-10 py-3.5 text-base font-bold text-white shadow-lg shadow-c-500/30 transition hover:bg-c-600"
                        @click="startSignup"
                    >
                        ابدأ الاشتراك
                    </button>
                </div>
            </div>

            <form v-else novalidate class="mx-auto flex w-full max-w-md flex-1 items-center" @submit.prevent="go">
                <div class="w-full rounded-3xl bg-surface p-7 text-k-900 shadow-2xl sm:p-8">
                    <div class="mb-6 flex items-center gap-1.5">
                        <span
                            v-for="n in LAST"
                            :key="n"
                            class="h-1.5 flex-1 rounded-full transition-colors"
                            :class="n <= step ? 'bg-c-500' : 'bg-k-200'"
                        ></span>
                    </div>
                    <h2 class="mb-5 text-xl font-extrabold">{{ stepTitles[step] }}</h2>

                    <div v-if="step === 1" class="space-y-4">
                        <div>
                            <label :class="labelCls">اسم المتجر</label>
                            <input v-model="form.store_name" type="text" autofocus placeholder="متجر النور" :class="inputCls" />
                            <p v-if="form.errors.store_name" :class="errCls">{{ form.errors.store_name }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">رابط المتجر</label>
                            <div class="flex items-center overflow-hidden rounded-xl border border-k-300 focus-within:border-c-500" dir="ltr">
                                <input v-model="form.subdomain" type="text" placeholder="elnoor" class="min-w-0 flex-1 px-4 py-3 text-base focus:outline-none" />
                                <span class="border-l border-k-300 bg-k-100 px-3 py-3 font-mono text-xs text-k-600">.{{ props.baseDomain }}</span>
                            </div>
                            <p v-if="form.errors.subdomain" :class="errCls">{{ form.errors.subdomain }}</p>
                            <p v-else-if="subdomain.message" class="mt-1.5 text-sm" :class="subdomain.available ? 'text-c-600' : 'text-m-600'">
                                {{ subdomain.message }}
                            </p>
                        </div>
                        <div>
                            <label :class="labelCls">العملة</label>
                            <select v-model="form.currency" :class="inputCls">
                                <option v-for="(label, code) in props.currencies" :key="code" :value="code">{{ label }}</option>
                            </select>
                            <p v-if="form.errors.currency" :class="errCls">{{ form.errors.currency }}</p>
                        </div>
                    </div>

                    <div v-else-if="step === 2" class="space-y-4">
                        <div>
                            <label :class="labelCls">اسمك</label>
                            <input v-model="form.owner_name" type="text" autofocus placeholder="أحمد محمد" :class="inputCls" />
                            <p v-if="form.errors.owner_name" :class="errCls">{{ form.errors.owner_name }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">البريد الإلكتروني</label>
                            <input v-model="form.email" type="email" dir="ltr" placeholder="you@example.com" :class="inputCls" />
                            <p v-if="form.errors.email" :class="errCls">{{ form.errors.email }}</p>
                        </div>
                    </div>

                    <div v-else-if="step === 3" class="space-y-4">
                        <div>
                            <label :class="labelCls">كلمة المرور</label>
                            <input v-model="form.password" type="password" autofocus autocomplete="new-password" :class="inputCls" />
                            <p v-if="form.errors.password" :class="errCls">{{ form.errors.password }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">تأكيد كلمة المرور</label>
                            <input v-model="form.password_confirmation" type="password" autocomplete="new-password" :class="inputCls" />
                            <p v-if="form.errors.password_confirmation" :class="errCls">{{ form.errors.password_confirmation }}</p>
                        </div>
                    </div>

                    <div v-else class="space-y-4">
                        <p class="text-sm text-k-600">
                            أرسلنا رمزًا من 6 أرقام إلى
                            <span dir="ltr" class="font-bold text-k-900">{{ form.email }}</span>
                        </p>
                        <div>
                            <input
                                v-model="form.otp"
                                type="text"
                                inputmode="numeric"
                                maxlength="6"
                                autocomplete="one-time-code"
                                autofocus
                                dir="ltr"
                                placeholder="••••••"
                                :class="[inputCls, 'text-center font-mono text-2xl tracking-[0.5em]']"
                            />
                            <p v-if="form.errors.otp" :class="errCls">{{ form.errors.otp }}</p>
                            <p v-else-if="notice" class="mt-1.5 text-sm text-k-600">{{ notice }}</p>
                        </div>
                        <p v-if="devCode" class="rounded-lg bg-y-100 px-3 py-2 text-xs text-k-700">
                            بيئة محلية (لا يوجد بريد فعلي): الرمز <span dir="ltr" class="font-mono font-bold">{{ devCode }}</span>
                        </p>
                        <button type="button" class="text-sm font-bold text-c-600 disabled:text-k-400" :disabled="resendIn > 0 || sending" @click="resend">
                            {{ resendIn > 0 ? `إعادة الإرسال بعد ${resendIn} ث` : 'إعادة إرسال الرمز' }}
                        </button>
                    </div>

                    <div class="mt-7 flex items-center justify-between gap-3">
                        <button type="button" class="rounded-xl border border-k-300 px-5 py-2.5 text-sm font-bold text-k-700 hover:bg-k-100" :disabled="busy" @click="back">
                            → السابق
                        </button>
                        <button
                            type="submit"
                            :disabled="busy"
                            class="rounded-xl bg-c-500 px-7 py-2.5 text-sm font-bold text-white shadow-lg shadow-c-500/20 transition hover:bg-c-600 disabled:opacity-60"
                        >
                            <template v-if="step === LAST">{{ form.processing ? 'جاري تجهيز متجرك...' : 'تأكيد وإنشاء المتجر' }}</template>
                            <template v-else>{{ sending ? 'جاري الإرسال...' : 'التالي ←' }}</template>
                        </button>
                    </div>
                </div>
            </form>
        </main>

        <footer v-if="step === 0" class="relative z-10 px-6 pb-6 text-center text-sm text-k-500">
            URCA SHOP · إحدى إصدارات "URCA TECH"
        </footer>
    </div>
</template>
