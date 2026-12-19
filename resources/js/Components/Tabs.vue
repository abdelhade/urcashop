<script setup lang="ts">
import { computed, ref } from 'vue';

export interface TabItem {
    key: string;
    label: string;
    /** عدد أخطاء التحقق داخل التاب (يظهر كشارة حمراء). */
    errors?: number;
}

const props = withDefaults(
    defineProps<{
        tabs: TabItem[];
        modelValue: string;
        numbered?: boolean;
        fill?: boolean;
    }>(),
    { numbered: true, fill: false },
);

const emit = defineEmits<{ 'update:modelValue': [key: string] }>();

const buttons = ref<HTMLButtonElement[]>([]);

const index = computed(() => Math.max(0, props.tabs.findIndex((t) => t.key === props.modelValue)));
const isFirst = computed(() => index.value === 0);
const isLast = computed(() => index.value === props.tabs.length - 1);

function go(i: number) {
    const tab = props.tabs[i];
    if (tab) {
        emit('update:modelValue', tab.key);
        buttons.value[i]?.focus();
    }
}

const root = ref<HTMLElement | null>(null);

const prev = () => go(index.value - 1);

/** "التالي" يتحقق من حقول التاب الحالي أولًا، فلا ينتقل المستخدم وفيه حقل مطلوب فارغ. */
function next() {
    const panel = root.value?.querySelector<HTMLElement>(`[data-tab="${props.modelValue}"]`);
    const invalid = panel?.querySelector<HTMLInputElement>('input:invalid, select:invalid, textarea:invalid');

    if (invalid) {
        invalid.focus();
        invalid.reportValidity();
        return;
    }

    go(index.value + 1);
}

function onKeydown(event: KeyboardEvent, i: number) {
    const rtl = getComputedStyle(event.currentTarget as HTMLElement).direction === 'rtl';
    const forward = rtl ? 'ArrowLeft' : 'ArrowRight';
    const backward = rtl ? 'ArrowRight' : 'ArrowLeft';

    if (event.key === forward) {
        event.preventDefault();
        go(Math.min(i + 1, props.tabs.length - 1));
    } else if (event.key === backward) {
        event.preventDefault();
        go(Math.max(i - 1, 0));
    } else if (event.key === 'Home') {
        event.preventDefault();
        go(0);
    } else if (event.key === 'End') {
        event.preventDefault();
        go(props.tabs.length - 1);
    }
}
</script>

<template>
    <div ref="root" :class="['flex flex-col', fill && 'min-h-0 flex-1']">
        <div role="tablist" class="flex shrink-0 gap-0.5 overflow-x-auto border-b border-k-200 bg-k-50 px-2 pt-1.5">
            <button
                v-for="(tab, i) in tabs"
                :key="tab.key"
                :ref="(el) => { if (el) buttons[i] = el as HTMLButtonElement; }"
                type="button"
                role="tab"
                :aria-selected="tab.key === modelValue"
                :tabindex="tab.key === modelValue ? 0 : -1"
                :class="[
                    'flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-t-md border-b-2 px-3 py-1.5 text-xs font-bold transition',
                    tab.key === modelValue
                        ? 'border-c-500 bg-surface text-k-900'
                        : 'border-transparent text-k-500 hover:bg-k-100 hover:text-k-800',
                ]"
                @click="go(i)"
                @keydown="onKeydown($event, i)"
            >
                <span
                    v-if="numbered"
                    :class="[
                        'flex size-4 items-center justify-center rounded-full text-[12px]',
                        tab.key === modelValue ? 'bg-c-500 text-white' : 'bg-k-200 text-k-600',
                    ]"
                >
                    {{ i + 1 }}
                </span>
                {{ tab.label }}
                <span
                    v-if="tab.errors"
                    class="flex min-w-4 items-center justify-center rounded-full bg-m-500 px-1 text-[12px] text-white"
                    :title="`${tab.errors} أخطاء في هذا التاب`"
                >
                    {{ tab.errors }}
                </span>
            </button>
        </div>

        <div :class="['p-4', fill && 'min-h-0 flex-1 overflow-y-auto']">
            <div
                v-for="tab in tabs"
                v-show="tab.key === modelValue"
                :key="tab.key"
                role="tabpanel"
                :data-tab="tab.key"
            >
                <slot :name="tab.key" />
            </div>
        </div>

        <div v-if="$slots.footer" class="shrink-0 border-t border-k-200 bg-k-50 px-3 py-2">
            <slot name="footer" :prev="prev" :next="next" :go="go" :index="index" :is-first="isFirst" :is-last="isLast" />
        </div>
    </div>
</template>
