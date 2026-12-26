<script setup lang="ts">
import { ref } from 'vue';

withDefaults(
    defineProps<{
        modelValue: string;
        autocomplete?: string;
        required?: boolean;
        minlength?: number;
        inputClass?: string;
    }>(),
    {
        autocomplete: 'current-password',
        required: false,
        inputClass:
            'w-full rounded-xl border border-k-300 px-3.5 py-2.5 pe-11 text-sm focus:border-c-600 focus:outline-none',
    },
);

defineEmits<{ 'update:modelValue': [value: string] }>();

const show = ref(false);
</script>

<template>
    <div class="relative" dir="ltr">
        <input
            :value="modelValue"
            :type="show ? 'text' : 'password'"
            :required="required"
            :minlength="minlength"
            :autocomplete="autocomplete"
            :class="inputClass"
            @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value)"
        />
        <button
            type="button"
            class="absolute inset-y-0 end-0 flex items-center px-3 text-k-500 hover:text-k-800"
            :aria-label="show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'"
            :aria-pressed="show"
            :title="show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'"
            @click="show = !show"
        >
            <svg
                v-if="show"
                viewBox="0 0 24 24"
                class="size-5"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M3 3l18 18" />
                <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8" />
                <path d="M9.9 5.1A10.8 10.8 0 0 1 12 5c7 0 10 7 10 7a18.5 18.5 0 0 1-3.2 4.4" />
                <path d="M6.1 6.1A18.5 18.5 0 0 0 2 12s3 7 10 7a10.8 10.8 0 0 0 4.2-.8" />
            </svg>
            <svg
                v-else
                viewBox="0 0 24 24"
                class="size-5"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z" />
                <circle cx="12" cy="12" r="3" />
            </svg>
        </button>
    </div>
</template>
