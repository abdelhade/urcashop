<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';
import { type ColorPalette, onColor, PALETTES } from '@/composables/useStorefrontTheme';

const props = defineProps<{ primary: string; accent: string }>();
const emit = defineEmits<{ select: [palette: ColorPalette]; close: [] }>();

const isCurrent = (p: ColorPalette) => p.primary.toLowerCase() === props.primary.toLowerCase() && p.accent.toLowerCase() === props.accent.toLowerCase();

function onKey(event: KeyboardEvent) {
    if (event.key === 'Escape') emit('close');
}

onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="emit('close')">
            <div role="dialog" aria-modal="true" aria-label="اقتراحات ألوان" class="flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden rounded-xl bg-surface text-k-800 shadow-2xl">
                <div class="flex items-center justify-between border-b border-k-200 px-4 py-3">
                    <div>
                        <h2 class="text-sm font-extrabold text-k-900">اقتراحات ألوان</h2>
                        <p class="text-[13px] text-k-500">اختر مجموعة لتطبيق اللون الأساسي ولون التمييز، ويمكنك تعديلهما بعدها.</p>
                    </div>
                    <button type="button" class="rounded-md px-2 py-1 text-lg leading-none text-k-400 hover:bg-k-100 hover:text-k-800" aria-label="إغلاق" @click="emit('close')">×</button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto p-4">
                    <div class="grid gap-2.5 sm:grid-cols-2 md:grid-cols-3">
                        <button
                            v-for="p in PALETTES"
                            :key="p.name"
                            type="button"
                            class="overflow-hidden rounded-lg border-2 text-start transition hover:-translate-y-0.5 hover:shadow-md"
                            :class="isCurrent(p) ? 'border-c-500' : 'border-k-200'"
                            @click="emit('select', p)"
                        >
                            <div class="flex h-14">
                                <span class="flex flex-[3] items-center justify-center text-[13px] font-bold" :style="{ backgroundColor: p.primary, color: onColor(p.primary) }">أساسي</span>
                                <span class="flex flex-[2] items-center justify-center text-[13px] font-bold" :style="{ backgroundColor: p.accent, color: onColor(p.accent) }">تمييز</span>
                            </div>
                            <div class="flex items-center justify-between gap-2 px-2.5 py-2">
                                <span class="text-xs font-extrabold text-k-900">{{ p.name }}</span>
                                <span v-if="isCurrent(p)" class="text-[13px] font-bold text-c-700">الحالي ✓</span>
                                <span v-else class="font-mono text-[12px] text-k-400" dir="ltr">{{ p.primary }}</span>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
