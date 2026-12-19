<script setup lang="ts">
import { computed, ref } from 'vue';
import { useElementSize } from '@/composables/useElementSize';
import { CMYK } from '@/theme';

export interface AreaPoint {
    label: string;
    full: string;
    a: number;
    b: number;
}

const props = withDefaults(
    defineProps<{
        data: AreaPoint[];
        aLabel: string;
        bLabel: string;
        aColor?: string;
        bColor?: string;
    }>(),
    { aColor: CMYK.cyan, bColor: CMYK.magenta },
);

const box = ref<HTMLElement | null>(null);
const { width, height } = useElementSize(box);

const pad = { l: 30, r: 10, t: 10, b: 20 };
const hoverIndex = ref<number | null>(null);

const innerW = computed(() => Math.max(width.value - pad.l - pad.r, 1));
const innerH = computed(() => Math.max(height.value - pad.t - pad.b, 1));

const maxValue = computed(() => {
    const raw = Math.max(1, ...props.data.flatMap((d) => [d.a, d.b]));
    const magnitude = 10 ** Math.floor(Math.log10(raw));
    const step = [1, 2, 2.5, 5, 10].find((s) => raw <= s * magnitude) ?? 10;
    return step * magnitude;
});

const ticks = computed(() => [0, 0.25, 0.5, 0.75, 1].map((t) => ({ value: Math.round(maxValue.value * t), y: pad.t + innerH.value * (1 - t) })));

function x(i: number): number {
    const n = props.data.length;
    return n <= 1 ? pad.l + innerW.value / 2 : pad.l + (i * innerW.value) / (n - 1);
}

function y(v: number): number {
    return pad.t + innerH.value - (v / maxValue.value) * innerH.value;
}

function linePath(key: 'a' | 'b'): string {
    return props.data.map((d, i) => `${i === 0 ? 'M' : 'L'}${x(i).toFixed(1)},${y(d[key]).toFixed(1)}`).join(' ');
}

function areaPath(key: 'a' | 'b'): string {
    if (props.data.length === 0) {
        return '';
    }
    const base = pad.t + innerH.value;
    return `${linePath(key)} L${x(props.data.length - 1).toFixed(1)},${base} L${x(0).toFixed(1)},${base} Z`;
}

const labelEvery = computed(() => Math.max(1, Math.ceil(props.data.length / Math.max(Math.floor(innerW.value / 46), 1))));

function onMove(event: PointerEvent) {
    const rect = (event.currentTarget as SVGElement).getBoundingClientRect();
    const px = event.clientX - rect.left - pad.l;
    const n = props.data.length;
    if (n === 0) {
        return;
    }
    const idx = n <= 1 ? 0 : Math.round((px / innerW.value) * (n - 1));
    hoverIndex.value = Math.min(Math.max(idx, 0), n - 1);
}

const hovered = computed(() => (hoverIndex.value === null ? null : props.data[hoverIndex.value]));
const tooltipLeft = computed(() => {
    if (hoverIndex.value === null) {
        return 0;
    }
    return Math.min(Math.max(x(hoverIndex.value) - 60, 4), Math.max(width.value - 124, 4));
});
</script>

<template>
    <div ref="box" class="relative h-full w-full min-h-0" dir="ltr">
        <svg
            v-if="width > 0 && height > 0"
            class="absolute inset-0"
            :width="width"
            :height="height"
            @pointermove="onMove"
            @pointerleave="hoverIndex = null"
        >
            <defs>
                <linearGradient id="areaA" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" :stop-color="aColor" stop-opacity="0.35" />
                    <stop offset="100%" :stop-color="aColor" stop-opacity="0.02" />
                </linearGradient>
                <linearGradient id="areaB" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" :stop-color="bColor" stop-opacity="0.3" />
                    <stop offset="100%" :stop-color="bColor" stop-opacity="0.02" />
                </linearGradient>
            </defs>

            <g v-for="t in ticks" :key="t.y">
                <line :x1="pad.l" :x2="width - pad.r" :y1="t.y" :y2="t.y" class="stroke-k-100" stroke-width="1" />
                <text :x="pad.l - 5" :y="t.y + 3" text-anchor="end" font-size="11" class="fill-k-400">{{ t.value }}</text>
            </g>

            <path :d="areaPath('a')" fill="url(#areaA)" />
            <path :d="areaPath('b')" fill="url(#areaB)" />
            <path :d="linePath('a')" fill="none" :stroke="aColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
            <path :d="linePath('b')" fill="none" :stroke="bColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />

            <template v-for="(d, i) in data" :key="d.full">
                <text
                    v-if="i % labelEvery === 0 || i === data.length - 1"
                    :x="x(i)"
                    :y="height - 5"
                    text-anchor="middle"
                    font-size="11"
                    class="fill-k-400"
                >
                    {{ d.label }}
                </text>
            </template>

            <g v-if="hoverIndex !== null && hovered">
                <line :x1="x(hoverIndex)" :x2="x(hoverIndex)" :y1="pad.t" :y2="pad.t + innerH" class="stroke-k-800/25" stroke-dasharray="3 3" />
                <circle :cx="x(hoverIndex)" :cy="y(hovered.a)" r="3.5" :fill="aColor" class="stroke-surface" stroke-width="1.5" />
                <circle :cx="x(hoverIndex)" :cy="y(hovered.b)" r="3.5" :fill="bColor" class="stroke-surface" stroke-width="1.5" />
            </g>
        </svg>

        <div
            v-if="hovered"
            class="k-fixed pointer-events-none absolute top-1 w-[120px] rounded-md bg-kd-800 px-2 py-1.5 text-[12px] text-white shadow-lg"
            :style="{ left: `${tooltipLeft}px` }"
        >
            <div class="mb-0.5 font-bold text-k-200">{{ hovered.full }}</div>
            <div class="flex items-center justify-between gap-2">
                <span class="flex items-center gap-1"><i class="inline-block size-1.5 rounded-full" :style="{ background: aColor }"></i>{{ aLabel }}</span>
                <b>{{ hovered.a }}</b>
            </div>
            <div class="flex items-center justify-between gap-2">
                <span class="flex items-center gap-1"><i class="inline-block size-1.5 rounded-full" :style="{ background: bColor }"></i>{{ bLabel }}</span>
                <b>{{ hovered.b }}</b>
            </div>
        </div>
    </div>
</template>
