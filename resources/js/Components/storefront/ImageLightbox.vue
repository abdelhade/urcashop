<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';

const props = defineProps<{
    images: { url: string; alt: string }[];
    index: number;
}>();

const emit = defineEmits<{ close: []; 'update:index': [index: number] }>();

const go = (to: number) => emit('update:index', (to + props.images.length) % props.images.length);

function onKey(event: KeyboardEvent) {
    if (event.key === 'Escape') emit('close');
    // The page is right-to-left: the left arrow moves forward.
    if (event.key === 'ArrowLeft') go(props.index + 1);
    if (event.key === 'ArrowRight') go(props.index - 1);
}

onMounted(() => {
    document.addEventListener('keydown', onKey);
    document.documentElement.style.overflow = 'hidden';
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    document.documentElement.style.overflow = '';
});
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-[70] flex items-center justify-center bg-black/85 p-4" role="dialog" aria-modal="true" aria-label="معرض الصور" @click.self="emit('close')">
            <button type="button" class="absolute left-4 top-4 flex size-10 items-center justify-center rounded-full bg-white/15 text-2xl leading-none text-white hover:bg-white/25" aria-label="إغلاق" @click="emit('close')">×</button>

            <img :src="images[index]?.url" :alt="images[index]?.alt" class="max-h-full max-w-full rounded-lg object-contain" />

            <template v-if="images.length > 1">
                <button type="button" class="absolute right-4 top-1/2 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/15 text-white hover:bg-white/25" aria-label="السابق" @click="go(index - 1)">
                    <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6" /></svg>
                </button>
                <button type="button" class="absolute left-4 top-1/2 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/15 text-white hover:bg-white/25" aria-label="التالي" @click="go(index + 1)">
                    <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m15 6-6 6 6 6" /></svg>
                </button>
                <div class="absolute bottom-4 rounded-full bg-black/50 px-3 py-1 text-xs font-bold text-white" dir="ltr">{{ index + 1 }} / {{ images.length }}</div>
            </template>
        </div>
    </Teleport>
</template>
