<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';
import { applyPreset, type Preset, PRESETS, type StorefrontConfig } from '@/composables/useStorefrontTheme';
import StorefrontPreview from './StorefrontPreview.vue';

const props = defineProps<{ config: StorefrontConfig; storeName: string; dark: boolean }>();
const emit = defineEmits<{ select: [preset: Preset]; close: [] }>();

const configFor = (preset: Preset) => applyPreset(props.config, preset);

function onKey(event: KeyboardEvent) {
    if (event.key === 'Escape') emit('close');
}

onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="emit('close')">
            <div role="dialog" aria-modal="true" aria-label="قوالب جاهزة" class="flex max-h-[88vh] w-full max-w-4xl flex-col overflow-hidden rounded-xl bg-surface text-k-800 shadow-2xl">
                <div class="flex items-center justify-between border-b border-k-200 px-4 py-3">
                    <div>
                        <h2 class="text-sm font-extrabold text-k-900">قوالب جاهزة</h2>
                        <p class="text-[13px] text-k-500">القالب يضبط الثيم والألوان والخط والأزرار والهيدر والأقسام معًا. النصوص والصور لا تتغير، ولا يُحفظ شيء قبل ضغط «حفظ».</p>
                    </div>
                    <button type="button" class="rounded-md px-2 py-1 text-lg leading-none text-k-400 hover:bg-k-100 hover:text-k-800" aria-label="إغلاق" @click="emit('close')">×</button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto p-4">
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <button
                            v-for="preset in PRESETS"
                            :key="preset.key"
                            type="button"
                            class="flex flex-col overflow-hidden rounded-lg border-2 border-k-200 text-start transition hover:-translate-y-0.5 hover:border-c-500 hover:shadow-md"
                            @click="emit('select', preset)"
                        >
                            <StorefrontPreview :config="configFor(preset)" :primary="preset.primary" :store-name="storeName" :motif="preset.key" :dark="dark && preset.color_mode !== 'light' || preset.color_mode === 'dark'" compact />
                            <div class="px-3 py-2">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-xs font-extrabold text-k-900">{{ preset.name }}</span>
                                    <span class="ms-auto flex overflow-hidden rounded-full">
                                        <i class="size-3" :style="{ backgroundColor: preset.primary }"></i>
                                        <i class="size-3" :style="{ backgroundColor: preset.accent }"></i>
                                    </span>
                                </div>
                                <div class="mt-0.5 text-[13px] text-k-500">{{ preset.description }}</div>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
