import { computed, ref } from 'vue';

export type ThemeMode = 'light' | 'dark';

const STORAGE_KEY = 'theme';

// The inline script in app.blade.php has already put the `dark` class on <html>
// before first paint, so the DOM is the source of truth.
const mode = ref<ThemeMode>(
    typeof document !== 'undefined' && document.documentElement.classList.contains('dark') ? 'dark' : 'light',
);

function apply(next: ThemeMode) {
    mode.value = next;
    document.documentElement.classList.toggle('dark', next === 'dark');
    try {
        localStorage.setItem(STORAGE_KEY, next);
    } catch {
        // Private mode / storage disabled: the choice just won't persist.
    }
}

function preferred(): ThemeMode {
    try {
        const saved = localStorage.getItem(STORAGE_KEY);
        if (saved === 'dark' || saved === 'light') {
            return saved;
        }
    } catch {
        // Fall through to the system preference.
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

function applyTransient(next: ThemeMode) {
    mode.value = next;
    document.documentElement.classList.toggle('dark', next === 'dark');
}

/**
 * The storefront can be pinned to light or dark by the merchant. Pinning never touches the
 * visitor's saved choice, so leaving the storefront restores it.
 */
export function pinStorefrontMode(colorMode: 'light' | 'dark' | 'both') {
    applyTransient(colorMode === 'both' ? preferred() : colorMode);
}

export function releaseStorefrontMode() {
    applyTransient(preferred());
}

export function useTheme() {
    return {
        mode,
        isDark: computed(() => mode.value === 'dark'),
        setTheme: apply,
        toggleTheme: () => apply(mode.value === 'dark' ? 'light' : 'dark'),
    };
}
