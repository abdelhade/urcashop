<script setup lang="ts">
import { ref } from 'vue';

defineProps<{
    label: string;
    hint?: string;
    url: string | null;
    busy?: boolean;
    error?: string;
    /** Wide preview box for banners, square-ish for logos. */
    wide?: boolean;
}>();

const emit = defineEmits<{ upload: [file: File]; remove: [] }>();

const input = ref<HTMLInputElement | null>(null);

function onChange(event: Event) {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];

    if (file) {
        emit('upload', file);
    }

    target.value = '';
}
</script>

<template>
    <div>
        <div class="mb-1 text-[14px] font-bold text-k-700">{{ label }}</div>
        <div class="flex items-center gap-3">
            <div
                class="flex shrink-0 items-center justify-center overflow-hidden rounded-lg border border-dashed border-k-300 bg-k-50"
                :class="wide ? 'h-20 w-40' : 'size-20'"
            >
                <img v-if="url" :src="url" :alt="label" class="h-full w-full" :class="wide ? 'object-cover' : 'object-contain p-1'" />
                <span v-else class="px-2 text-center text-[13px] text-k-400">لا توجد صورة</span>
            </div>
            <div class="space-y-1.5">
                <div class="flex flex-wrap gap-1.5">
                    <button
                        type="button"
                        :disabled="busy"
                        class="rounded-md bg-kd-800 px-3 py-1.5 text-xs font-bold text-white hover:bg-kd-900 disabled:opacity-50"
                        @click="input?.click()"
                    >
                        {{ busy ? 'جاري الرفع...' : url ? 'استبدال' : 'رفع صورة' }}
                    </button>
                    <button v-if="url" type="button" :disabled="busy" class="rounded-md border border-k-200 px-3 py-1.5 text-xs font-bold text-m-600 hover:bg-m-50 disabled:opacity-50" @click="emit('remove')">
                        حذف
                    </button>
                </div>
                <p v-if="hint" class="text-[13px] text-k-400">{{ hint }}</p>
                <p v-if="error" class="text-[14px] text-m-600">{{ error }}</p>
            </div>
            <input ref="input" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" @change="onChange" />
        </div>
    </div>
</template>
