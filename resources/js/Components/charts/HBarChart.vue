<script setup lang="ts">
import { computed } from 'vue';
import { CMYK_SERIES } from '@/theme';

export interface BarItem {
    label: string;
    value: number;
    hint?: string;
}

const props = defineProps<{
    items: BarItem[];
}>();

const max = computed(() => Math.max(1, ...props.items.map((i) => i.value)));
</script>

<template>
    <div class="flex h-full min-h-0 flex-col justify-around gap-1.5 overflow-y-auto">
        <div v-if="items.length === 0" class="py-6 text-center text-[13px] text-k-400">لا توجد بيانات</div>
        <div v-for="(item, idx) in items" :key="item.label" class="text-[13px]">
            <div class="mb-0.5 flex items-center justify-between gap-2">
                <span class="truncate font-semibold text-k-700">{{ item.label }}</span>
                <span class="shrink-0 font-bold text-k-800">
                    {{ item.value }}
                    <span v-if="item.hint" class="font-normal text-k-400">{{ item.hint }}</span>
                </span>
            </div>
            <div class="h-2 overflow-hidden rounded-full bg-k-100">
                <div
                    class="h-full rounded-full transition-all duration-500"
                    :style="{ width: `${(item.value / max) * 100}%`, background: CMYK_SERIES[idx % CMYK_SERIES.length] }"
                ></div>
            </div>
        </div>
    </div>
</template>
