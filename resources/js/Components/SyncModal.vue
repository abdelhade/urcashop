<script setup lang="ts">
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';

export interface SyncSettings {
    url: string;
    username: string;
    has_password: boolean;
    store_id: number | null;
    store_name: string | null;
    last_synced_at: string | null;
}

interface SyncSummary {
    total: number;
    created: number;
    updated: number;
    unchanged: number;
    skipped_no_code: number;
    skipped_limit: number;
}

const props = defineProps<{ program: string; programName: string; settings: SyncSettings }>();
const emit = defineEmits<{ close: [] }>();

const form = reactive({
    url: props.settings.url,
    username: props.settings.username,
    password: '',
    store_id: props.settings.store_id as number | null,
});

const stores = ref<{ id: number; name: string }[]>(
    props.settings.store_id ? [{ id: props.settings.store_id, name: props.settings.store_name || `#${props.settings.store_id}` }] : [],
);
const loadingStores = ref(false);
const syncing = ref(false);
const error = ref('');
const summary = ref<SyncSummary | null>(null);
const busy = computed(() => loadingStores.value || syncing.value);

const lastSynced = computed(() =>
    props.settings.last_synced_at ? new Date(props.settings.last_synced_at).toLocaleString('ar-EG') : null,
);

function errorMessage(e: unknown): string {
    const data = axios.isAxiosError(e) ? e.response?.data : null;
    if (data?.errors) return Object.values(data.errors as Record<string, string[]>)[0]?.[0] ?? 'تحقق من البيانات.';
    if (data?.message) return data.message;
    if (axios.isAxiosError(e) && e.response?.status === 429) return 'محاولات كثيرة، انتظر دقيقة ثم حاول مرة أخرى.';
    return 'حدث خطأ غير متوقع، حاول مرة أخرى.';
}

async function loadStores() {
    error.value = '';
    loadingStores.value = true;
    try {
        const { data } = await axios.post(`/dashboard/integrations/${props.program}/stores`, {
            url: form.url,
            username: form.username,
            password: form.password || null,
        });
        stores.value = data.stores;
        if (!stores.value.some((s) => s.id === form.store_id)) {
            form.store_id = stores.value.length === 1 ? stores.value[0].id : null;
        }
        if (!stores.value.length) error.value = 'لا توجد مخازن في يوركا.';
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loadingStores.value = false;
    }
}

async function sync() {
    error.value = '';
    summary.value = null;
    syncing.value = true;
    try {
        const { data } = await axios.post(`/dashboard/integrations/${props.program}/sync`, {
            url: form.url,
            username: form.username,
            password: form.password || null,
            store_id: form.store_id,
            store_name: stores.value.find((s) => s.id === form.store_id)?.name ?? null,
        });
        summary.value = data.summary;
        router.reload();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        syncing.value = false;
    }
}

function close() {
    if (!syncing.value) emit('close');
}

function onKey(event: KeyboardEvent) {
    if (event.key === 'Escape') close();
}

onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));

const inputCls =
    'w-full rounded-md border border-k-200 bg-surface px-2.5 py-1.5 text-xs focus:border-c-500 focus:outline-none focus:ring-1 focus:ring-c-500 disabled:opacity-60';
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="close">
            <div role="dialog" aria-modal="true" :aria-label="`مزامنة مع ${programName}`" class="w-full max-w-md overflow-hidden rounded-xl bg-surface text-k-800 shadow-2xl">
                <div class="flex items-center justify-between border-b border-k-200 px-4 py-3">
                    <div>
                        <h2 class="text-sm font-extrabold text-k-900">مزامنة مع {{ programName }}</h2>
                        <p class="text-[13px] text-k-500">
                            يجلب الأصناف المفعّل عليها «متجر إلكتروني». الكود هو الأساس: الموجود يتحدث سعره وكميته ويظل اسمه كما هو هنا، والجديد يُضاف كمنتج نشط.
                        </p>
                    </div>
                    <button type="button" class="rounded-md px-2 py-1 text-lg leading-none text-k-400 hover:bg-k-100 hover:text-k-800" aria-label="إغلاق" @click="close">×</button>
                </div>

                <form class="space-y-3 p-4" @submit.prevent="sync">
                    <label class="block">
                        <span class="mb-1 block text-[13px] font-semibold text-k-600">الرابط</span>
                        <input v-model="form.url" type="text" dir="ltr" placeholder="company.urca-eg.com أو company فقط" :class="inputCls" :disabled="busy" required />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[13px] font-semibold text-k-600">اسم المستخدم أو البريد</span>
                        <input v-model="form.username" type="text" dir="ltr" autocomplete="username" :class="inputCls" :disabled="busy" required />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[13px] font-semibold text-k-600">كلمة المرور</span>
                        <input
                            v-model="form.password"
                            type="password"
                            dir="ltr"
                            autocomplete="current-password"
                            :placeholder="settings.has_password ? 'محفوظة — اتركها فارغة لاستخدامها' : ''"
                            :class="inputCls"
                            :disabled="busy"
                        />
                    </label>
                    <div>
                        <span class="mb-1 block text-[13px] font-semibold text-k-600">المخزن</span>
                        <div class="flex gap-1.5">
                            <select v-model="form.store_id" :class="inputCls" :disabled="busy || !stores.length">
                                <option :value="null" disabled>{{ stores.length ? 'اختر المخزن' : 'اضغط «تحميل المخازن»' }}</option>
                                <option v-for="s in stores" :key="s.id" :value="s.id">{{ s.name }}</option>
                            </select>
                            <button
                                type="button"
                                class="shrink-0 rounded-md border border-k-200 px-2.5 text-xs font-semibold text-k-700 hover:bg-k-100 disabled:opacity-50"
                                :disabled="busy || !form.url || !form.username"
                                @click="loadStores"
                            >
                                {{ loadingStores ? 'جارٍ التحميل…' : 'تحميل المخازن' }}
                            </button>
                        </div>
                    </div>

                    <p v-if="error" class="rounded-md bg-m-50 px-3 py-2 text-xs font-semibold text-m-700">{{ error }}</p>

                    <div v-if="summary" class="rounded-md bg-c-50 px-3 py-2 text-xs text-c-700">
                        <div class="font-bold">تمت المزامنة — {{ summary.total }} صنف من {{ programName }}</div>
                        <div>جديد: {{ summary.created }} · تم تحديثه: {{ summary.updated }} · بدون تغيير: {{ summary.unchanged }}</div>
                        <div v-if="summary.skipped_no_code">تم تخطي {{ summary.skipped_no_code }} (بدون كود أو كود مكرر)</div>
                        <div v-if="summary.skipped_limit" class="font-semibold text-m-700">
                            لم يُضف {{ summary.skipped_limit }} صنف لأنك وصلت للحد الأقصى للمنتجات في باقتك.
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-1">
                        <span class="text-[12px] text-k-400">
                            <template v-if="lastSynced">آخر مزامنة: {{ lastSynced }}</template>
                        </span>
                        <button
                            type="submit"
                            class="rounded-md bg-c-500 px-4 py-1.5 text-xs font-bold text-white hover:bg-c-600 disabled:opacity-50"
                            :disabled="busy || !form.store_id"
                        >
                            {{ syncing ? 'جارٍ المزامنة…' : 'مزامنة' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>
