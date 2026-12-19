<script setup lang="ts">
import { useTheme } from '@/composables/useTheme';

withDefaults(defineProps<{ floating?: boolean }>(), { floating: false });

const { isDark, toggleTheme } = useTheme();
</script>

<template>
    <button
        type="button"
        :title="isDark ? 'الوضع الفاتح' : 'الوضع الداكن'"
        :aria-label="isDark ? 'التبديل إلى الوضع الفاتح' : 'التبديل إلى الوضع الداكن'"
        class="inline-flex size-8 shrink-0 items-center justify-center rounded-md border border-k-200 bg-surface text-k-700 transition hover:bg-k-100"
        :class="floating ? 'fixed end-4 top-4 z-50 shadow-md' : ''"
        @click="toggleTheme"
    >
        <!-- sun (shown in dark mode) -->
        <svg v-if="isDark" viewBox="0 0 24 24" class="size-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <circle cx="12" cy="12" r="4" />
            <path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" />
        </svg>
        <!-- moon (shown in light mode) -->
        <svg v-else viewBox="0 0 24 24" class="size-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z" />
        </svg>
    </button>
</template>
