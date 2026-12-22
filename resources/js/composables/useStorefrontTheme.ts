export type StorefrontThemeName = 'brutal' | 'radius' | 'glass' | 'minimal';
export type ColorMode = 'light' | 'dark' | 'both';

export interface SectionConfig {
    enabled: boolean;
    limit: number;
}

export interface Palette {
    background: string | null;
    surface: string | null;
    text: string | null;
}

export interface StorefrontConfig {
    theme: StorefrontThemeName;
    color_mode: ColorMode;
    colors: { accent: string; light: Palette; dark: Palette };
    home: {
        announcement: string;
        hero: { enabled: boolean; title: string; subtitle: string };
        categories: { enabled: boolean };
        sections: Record<'best_sellers' | 'most_visited' | 'new_arrivals' | 'on_sale', SectionConfig>;
        all_products: { enabled: boolean; per_page: number };
    };
    product: Record<'recommended' | 'most_visited' | 'new_arrivals', SectionConfig>;
}

export const DEFAULT_PRIMARY = '#00aeef';
export const DEFAULT_ACCENT = '#ec008c';

const BASE = {
    light: { background: '#f6f6f7', text: '#141213' },
    dark: { background: '#0f0e10', text: '#f4f4f5' },
};

/** Text color that stays readable on top of a solid brand color. */
export function onColor(hex: string): string {
    const n = Number.parseInt(hex.replace('#', ''), 16);
    if (Number.isNaN(n)) return '#ffffff';

    const channel = (v: number) => {
        const c = v / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    };
    const luminance = 0.2126 * channel((n >> 16) & 255) + 0.7152 * channel((n >> 8) & 255) + 0.0722 * channel(n & 255);

    return luminance > 0.5 ? '#141213' : '#ffffff';
}

const mix = (color: string, percent: number, into: string) => `color-mix(in srgb, ${color} ${percent}%, ${into})`;

/**
 * CSS variables for one color mode. Everything is derived from a handful of colors:
 * the Tailwind c-* ramp follows the primary color and, when the merchant picked custom
 * background/text colors, the whole neutral k-* ramp is rebuilt from them.
 */
export function storefrontVars(primary: string, config: StorefrontConfig, dark: boolean): Record<string, string> {
    const accent = config.colors.accent || DEFAULT_ACCENT;
    const palette = dark ? config.colors.dark : config.colors.light;
    const surface = 'var(--color-surface)';
    const strong = 'var(--color-k-900)';

    const vars: Record<string, string> = {
        '--sf-primary': primary,
        '--sf-accent': accent,
        '--sf-on-primary': onColor(primary),
        '--sf-on-accent': onColor(accent),
        '--color-c-50': mix(primary, 10, surface),
        '--color-c-100': mix(primary, 18, surface),
        '--color-c-200': mix(primary, 32, surface),
        '--color-c-300': mix(primary, 55, surface),
        '--color-c-400': mix(primary, 82, surface),
        '--color-c-500': primary,
        '--color-c-600': mix(primary, 84, strong),
        '--color-c-700': mix(primary, 66, strong),
        '--color-c-800': mix(primary, 48, strong),
        '--color-c-900': mix(primary, 32, strong),
    };

    if (palette.surface) {
        vars['--color-surface'] = palette.surface;
    }

    if (palette.background || palette.text) {
        const bg = palette.background ?? BASE[dark ? 'dark' : 'light'].background;
        const text = palette.text ?? BASE[dark ? 'dark' : 'light'].text;
        const tint = (percent: number) => mix(text, percent, bg);

        Object.assign(vars, {
            '--color-k-50': bg,
            '--color-k-100': tint(6),
            '--color-k-200': tint(13),
            '--color-k-300': tint(25),
            '--color-k-400': tint(45),
            '--color-k-500': tint(62),
            '--color-k-600': tint(74),
            '--color-k-700': tint(86),
            '--color-k-800': tint(94),
            '--color-k-900': text,
            '--color-k-950': text,
        });
    }

    return vars;
}

export function storefrontRootClass(config: StorefrontConfig, dark = false): string[] {
    return ['sf-root', `sf-theme-${config.theme}`, dark ? 'dark' : ''].filter(Boolean);
}
