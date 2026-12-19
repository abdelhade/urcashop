<script setup lang="ts">
import { computed } from 'vue';

export interface DonutItem {
    label: string;
    value: number;
    color: string;
}

const props = defineProps<{
    items: DonutItem[];
    centerLabel?: string;
}>();

const radius = 38;
const circumference = 2 * Math.PI * radius;

const total = computed(() => props.items.reduce((sum, i) => sum + i.value, 0));

const segments = computed(() => {
    let offset = 0;
    return props.items.map((item) => {
        const length = total.value > 0 ? (item.value / total.value) * circumference : 0;
        const seg = { ...item, length, offset };
        offset += length;
        return seg;
    });
});
</script>

<template>
    <div class="flex h-full min-h-0 flex-col gap-2">
        <div class="relative min-h-0 flex-1">
            <svg viewBox="0 0 100 100" class="absolute inset-0 h-full w-full">
                <circle cx="50" cy="50" :r="radius" fill="none" class="stroke-k-100" stroke-width="13" />
                <circle
                    v-for="seg in segments"
                    :key="seg.label"
                    cx="50"
                    cy="50"
                    :r="radius"
                    fill="none"
                    :stroke="seg.color"
                    stroke-width="13"
                    :stroke-dasharray="`${seg.length} ${circumference - seg.length}`"
                    :stroke-dashoffset="-seg.offset"
                    transform="rotate(-90 50 50)"
                />
                <text x="50" y="49" text-anchor="middle" font-size="15" font-weight="800" class="fill-k-900">{{ total }}</text>
                <text x="50" y="60" text-anchor="middle" font-size="7" class="fill-k-400">{{ centerLabel }}</text>
            </svg>
        </div>

        <ul class="flex flex-wrap justify-center gap-x-3 gap-y-1 text-[13px] text-k-600">
            <li v-for="seg in segments" :key="seg.label" class="flex items-center gap-1">
                <i class="inline-block size-2 rounded-sm" :style="{ background: seg.color }"></i>
                <span>{{ seg.label }}</span>
                <b class="text-k-800">{{ seg.value }}</b>
            </li>
        </ul>
    </div>
</template>
