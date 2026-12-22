<script setup lang="ts">
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    modelValue: string | null;
    label: string;
    /** Color shown in the picker while the value is empty (the theme's own color). */
    fallback: string;
    /** Allows clearing the value, meaning "use the theme default". */
    nullable?: boolean;
    error?: string;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const text = ref(props.modelValue ?? '');
watch(
    () => props.modelValue,
    (value) => (text.value = value ?? ''),
);

const picker = computed(() => props.modelValue ?? props.fallback);

function commit(raw: string) {
    const hex = raw.trim();

    if (/^#[0-9a-f]{6}$/i.test(hex)) {
        emit('update:modelValue', hex.toLowerCase());
    } else if (hex === '' && props.nullable) {
        emit('update:modelValue', null);
    }
}
</script>

<template>
    <div>
        <label class="mb-1 block text-[14px] font-bold text-k-700">{{ label }}</label>
        <div class="flex items-center gap-1.5">
            <input
                type="color"
                :value="picker"
                :aria-label="label"
                class="size-8 shrink-0 cursor-pointer rounded-md border border-k-300 bg-surface p-0.5"
                @input="emit('update:modelValue', ($event.target as HTMLInputElement).value.toLowerCase())"
            />
            <input
                v-model="text"
                type="text"
                dir="ltr"
                maxlength="7"
                :placeholder="nullable ? 'تلقائي' : fallback"
                class="w-24 rounded-md border border-k-300 bg-surface px-2 py-1.5 font-mono text-xs focus:border-c-500 focus:outline-none"
                @change="commit(text)"
                @keyup.enter="commit(text)"
            />
            <button
                v-if="nullable && modelValue"
                type="button"
                class="text-[13px] font-bold text-k-400 hover:text-m-600"
                @click="emit('update:modelValue', null)"
            >
                إعادة
            </button>
        </div>
        <p v-if="error" class="mt-0.5 text-[14px] text-m-600">{{ error }}</p>
    </div>
</template>
