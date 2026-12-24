<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';
import { type StorefrontConfig, type StorefrontThemeName, THEME_INFO } from '@/composables/useStorefrontTheme';
import StorefrontPreview from './StorefrontPreview.vue';

defineProps<{
    themes: Record<StorefrontThemeName, string>;
    current: StorefrontThemeName;
    config: StorefrontConfig;
    primary: string;
    storeName: string;
    dark: boolean;
    logoUrl?: string | null;
    bannerUrl?: string | null;
}>();
const emit = defineEmits<{ select: [theme: StorefrontThemeName]; close: [] }>();

function onKey(event: KeyboardEvent) {
    if (event.key === 'Escape') emit('close');
}

onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="emit('close')">
            <div role="dialog" aria-modal="true" aria-label="اختيار الثيم" class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-xl bg-surface text-k-800 shadow-2xl">
                <div class="flex items-center justify-between border-b border-k-200 px-4 py-3">
                    <div>
                        <h2 class="text-sm font-extrabold text-k-900">اختيار الثيم</h2>
                        <p class="text-[13px] text-k-500">الثيم يغيّر شكل الأسطح والحواف والظلال فقط، وباقي إعداداتك تبقى كما هي. لا يُحفظ شيء قبل ضغط «حفظ».</p>
                    </div>
                    <button type="button" class="rounded-md px-2 py-1 text-lg leading-none text-k-400 hover:bg-k-100 hover:text-k-800" aria-label="إغلاق" @click="emit('close')">×</button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto p-4">
                    <div class="grid gap-4 md:grid-cols-2">
                        <button
                            v-for="(label, key) in themes"
                            :key="key"
                            type="button"
                            class="flex flex-col overflow-hidden rounded-lg border-2 text-start transition hover:-translate-y-0.5 hover:shadow-md"
                            :class="current === key ? 'border-c-500 bg-c-50' : 'border-k-200 hover:border-c-500'"
                            @click="emit('select', key)"
                        >
                            <StorefrontPreview
                                :config="{ ...config, theme: key }"
                                :primary="primary"
                                :store-name="storeName"
                                :dark="dark"
                                :logo-url="logoUrl"
                                :banner-url="bannerUrl"
                                class="pointer-events-none !rounded-none"
                            />
                            <div class="px-3 py-2">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-xs font-extrabold text-k-900">{{ label }}</span>
                                    <span v-if="current === key" class="ms-auto text-[13px] font-bold text-c-700">الحالي ✓</span>
                                </div>
                                <div class="mt-0.5 text-[13px] text-k-500">{{ THEME_INFO[key] }}</div>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
