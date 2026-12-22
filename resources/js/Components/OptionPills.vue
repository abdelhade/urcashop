<script setup lang="ts">
defineProps<{
    modelValue: string;
    options: Record<string, string>;
    name: string;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
</script>

<template>
    <div class="flex flex-wrap gap-1.5" role="radiogroup">
        <label
            v-for="(label, key) in options"
            :key="key"
            class="cursor-pointer rounded-md border px-3 py-1.5 text-xs font-bold transition"
            :class="modelValue === key ? 'border-c-500 bg-c-50 text-k-900' : 'border-k-200 text-k-600 hover:bg-k-50'"
        >
            <input type="radio" :name="name" :value="key" :checked="modelValue === key" class="sr-only" @change="emit('update:modelValue', String(key))" />
            {{ label }}
        </label>
    </div>
</template>
