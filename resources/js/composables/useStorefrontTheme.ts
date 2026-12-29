export type StorefrontThemeName = 'brutal' | 'radius' | 'glass' | 'minimal' | 'neo' | 'retro' | 'luxe';
export type ColorMode = 'light' | 'dark' | 'both';
export type FontKey = 'cairo' | 'tajawal' | 'almarai' | 'ibm_plex' | 'changa' | 'amiri';
export type FontSize = 'sm' | 'md' | 'lg';
export type RadiusKey = 'theme' | 'none' | 'sm' | 'md' | 'lg' | 'xl';
export type Density = 'compact' | 'comfortable' | 'spacious';
export type ButtonStyle = 'solid' | 'outline' | 'soft';
export type ButtonShape = 'theme' | 'square' | 'rounded' | 'pill';
export type HeaderStyle = 'surface' | 'transparent' | 'primary';
export type HeroBackground = 'solid' | 'gradient' | 'image';
export type GradientDirection = 'diagonal' | 'horizontal' | 'vertical';

export interface SectionConfig {
    enabled: boolean;
    limit: number;
}

export interface Palette {
    background: string | null;
    surface: string | null;
    text: string | null;
}

export interface DesignConfig {
    font: FontKey;
    font_size: FontSize;
    radius: RadiusKey;
    density: Density;
    button_style: ButtonStyle;
    button_shape: ButtonShape;
}

export interface HeaderConfig {
    sticky: boolean;
    style: HeaderStyle;
    show_name: boolean;
    show_tagline: boolean;
    show_search: boolean;
}

export type RevealKey = 'none' | 'fade' | 'rise' | 'zoom';
export type SpeedKey = 'fast' | 'normal' | 'slow';
export type CardHover = 'none' | 'shadow' | 'lift' | 'zoom' | 'glow';
export type ButtonHover = 'none' | 'lift' | 'grow' | 'glow';
export type HeroMotion = 'none' | 'zoom';
export type WidthKey = 'narrow' | 'normal' | 'wide';
export type HeroHeight = 'compact' | 'normal' | 'tall';
export type TitleStyle = 'bar' | 'plain' | 'underline' | 'center';
export type ImageRatio = 'square' | 'portrait' | 'landscape';
export type CardStyle = 'border' | 'shadow' | 'flat';
export type FooterStyle = 'surface' | 'dark' | 'primary';

export interface MotionConfig {
    reveal: RevealKey;
    speed: SpeedKey;
    card_hover: CardHover;
    button_hover: ButtonHover;
    hero: HeroMotion;
}

export interface LayoutConfig {
    width: WidthKey;
    columns: number;
    hero_height: HeroHeight;
    hero_align: 'start' | 'center';
    section_title: TitleStyle;
}

export interface CardsConfig {
    image_ratio: ImageRatio;
    style: CardStyle;
    show_category: boolean;
    show_badges: boolean;
    show_compare_price: boolean;
}

export interface FooterConfig {
    style: FooterStyle;
    text: string;
    show_contact: boolean;
}

export interface ExtrasConfig {
    whatsapp: { enabled: boolean; number: string; message: string };
    scroll_top: boolean;
}

export interface ProductPageConfig {
    thumbs: 'below' | 'side' | 'none';
    gallery_side: 'start' | 'end';
    image_ratio: ImageRatio;
    zoom: 'none' | 'hover' | 'lightbox';
    sticky_gallery: boolean;
    show_breadcrumb: boolean;
    show_category: boolean;
    show_sku: boolean;
    show_stock: boolean;
    show_share: boolean;
    show_trust: boolean;
    show_buy_now: boolean;
    sticky_bar: boolean;
    enter: RevealKey;
    image_change: 'none' | 'fade' | 'slide' | 'zoom';
    cart_feedback: 'none' | 'pop' | 'fly';
    price_flash: boolean;
}

export interface CarouselSlide {
    id: string;
    image: string;
    image_url: string | null;
    /** Separate picture for narrow screens. */
    mobile_image_url: string | null;
    title: string;
    subtitle: string;
    button: string;
    link: string;
    enabled: boolean;
    /** Inclusive Y-m-d dates; empty means no limit. */
    starts_at: string | null;
    ends_at: string | null;
}

export interface CarouselConfig {
    enabled: boolean;
    autoplay: boolean;
    interval: number;
    arrows: boolean;
    dots: boolean;
    height: HeroHeight;
    transition: 'fade' | 'slide' | 'zoom' | 'none';
    speed: 'fast' | 'normal' | 'slow';
    loop: boolean;
    pause_on_hover: boolean;
    text_position: 'bottom' | 'center' | 'top';
    text_align: 'start' | 'center';
    /** Darkness of the layer over the pictures, in percent. */
    shade: number;
    radius: 'theme' | 'none' | 'md' | 'xl';
    arrow_style: 'circle' | 'square' | 'minimal';
    dot_style: 'dots' | 'dashes' | 'numbers';
    slides: CarouselSlide[];
}

export interface StorefrontConfig {
    theme: StorefrontThemeName;
    color_mode: ColorMode;
    colors: { accent: string; light: Palette; dark: Palette };
    design: DesignConfig;
    header: HeaderConfig;
    motion: MotionConfig;
    layout: LayoutConfig;
    cards: CardsConfig;
    footer: FooterConfig;
    extras: ExtrasConfig;
    product_page: ProductPageConfig;
    home: {
        announcement: string;
        carousel: CarouselConfig;
        hero: {
            enabled: boolean;
            title: string;
            subtitle: string;
            overlay: boolean;
            background: HeroBackground;
            gradient: { from: string | null; to: string | null; direction: GradientDirection };
        };
        categories: { enabled: boolean };
        sections: Record<'best_sellers' | 'most_visited' | 'new_arrivals' | 'on_sale', SectionConfig>;
        all_products: { enabled: boolean; per_page: number };
    };
    product: Record<'recommended' | 'most_visited' | 'new_arrivals', SectionConfig>;
}

export interface ColorPalette {
    name: string;
    primary: string;
    accent: string;
}

/** Suggested primary + accent pairs offered in the dashboard. */
export const PALETTES: ColorPalette[] = [
    { name: 'سماوي وماجنتا', primary: '#00aeef', accent: '#ec008c' },
    { name: 'زمردي', primary: '#059669', accent: '#f59e0b' },
    { name: 'غروب', primary: '#f97316', accent: '#7c3aed' },
    { name: 'ملكي', primary: '#4f46e5', accent: '#f43f5e' },
    { name: 'توت', primary: '#be185d', accent: '#0d9488' },
    { name: 'ليلي', primary: '#1e293b', accent: '#f59e0b' },
    { name: 'وردي ناعم', primary: '#ec4899', accent: '#6366f1' },
    { name: 'ذهبي', primary: '#b45309', accent: '#0f766e' },
    { name: 'أحمر جريء', primary: '#dc2626', accent: '#111827' },
    { name: 'أخضر طبيعي', primary: '#16a34a', accent: '#ca8a04' },
    { name: 'بنفسجي', primary: '#7c3aed', accent: '#06b6d4' },
    { name: 'أسود كلاسيك', primary: '#111111', accent: '#ef4444' },
];

/** One-line description of each theme shown in the dashboard. */
export const THEME_INFO: Record<StorefrontThemeName, string> = {
    brutal: 'حواف حادة وحدود سميكة وظلال صلبة',
    radius: 'زوايا دائرية وظلال ناعمة',
    glass: 'أسطح شفافة بتأثير زجاجي ضبابي',
    minimal: 'بسيط ونظيف بخطوط رفيعة بلا ظلال',
    neo: 'أسطح بارزة ناعمة بنفس لون الخلفية',
    retro: 'ورق دافئ وحدود حبر وظلال مزاحة',
    luxe: 'عاجي وأسود مع خطوط ذهبية رفيعة',
};

export const DEFAULT_PRIMARY = '#00aeef';
export const DEFAULT_ACCENT = '#ec008c';

const BASE = {
    light: { background: '#f6f6f7', text: '#141213' },
    dark: { background: '#0f0e10', text: '#f4f4f5' },
};

/** Cairo is already loaded by the app shell; the rest are fetched on demand. */
export const FONT_FAMILIES: Record<FontKey, { family: string; css: string | null; serif?: boolean }> = {
    cairo: { family: "'Cairo'", css: null },
    tajawal: { family: "'Tajawal'", css: 'tajawal:400,500,700,800' },
    almarai: { family: "'Almarai'", css: 'almarai:400,700,800' },
    ibm_plex: { family: "'IBM Plex Sans Arabic'", css: 'ibm-plex-sans-arabic:400,500,600,700' },
    changa: { family: "'Changa'", css: 'changa:400,500,600,700,800' },
    amiri: { family: "'Amiri'", css: 'amiri:400,700', serif: true },
};

/** Adds the stylesheet for a font once; safe to call repeatedly. */
export function loadFont(key: FontKey) {
    const css = FONT_FAMILIES[key]?.css;
    if (!css || typeof document === 'undefined') return;

    const id = `sf-font-${key}`;
    if (document.getElementById(id)) return;

    const link = document.createElement('link');
    link.id = id;
    link.rel = 'stylesheet';
    link.href = `https://fonts.bunny.net/css?family=${css}&display=swap`;
    document.head.appendChild(link);
}

const FONT_SCALE: Record<FontSize, number> = { sm: 0.92, md: 1, lg: 1.1 };
const SPACING: Record<Density, string> = { compact: '0.2rem', comfortable: '0.25rem', spacious: '0.3125rem' };

/** [md, lg, xl, 2xl, 3xl] radii in rem, plus the radius used by pills. */
const RADIUS: Record<Exclude<RadiusKey, 'theme'>, { scale: number[]; pill: string }> = {
    none: { scale: [0, 0, 0, 0, 0], pill: '0' },
    sm: { scale: [0.25, 0.25, 0.375, 0.5, 0.5], pill: '0.375rem' },
    md: { scale: [0.5, 0.625, 0.75, 1, 1.25], pill: '9999px' },
    lg: { scale: [0.75, 1, 1.25, 1.5, 2], pill: '9999px' },
    xl: { scale: [1, 1.25, 1.75, 2.25, 3], pill: '9999px' },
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
 * background/text colors, the whole neutral k-* ramp is rebuilt from them. Typography,
 * density and corner radius override the Tailwind theme tokens the storefront utilities read.
 */
export function storefrontVars(primary: string, config: StorefrontConfig, dark: boolean): Record<string, string> {
    const accent = config.colors.accent || DEFAULT_ACCENT;
    const palette = dark ? config.colors.dark : config.colors.light;
    const design = config.design;
    const surface = 'var(--color-surface)';
    const strong = 'var(--color-k-900)';

    const font = FONT_FAMILIES[design.font] ?? FONT_FAMILIES.cairo;
    const fallback = font.serif ? "'Amiri', 'Cairo', ui-serif, serif" : "'Cairo', ui-sans-serif, system-ui, sans-serif";

    const vars: Record<string, string> = {
        '--sf-cols': String(config.layout?.columns ?? 4),
        '--sf-primary': primary,
        '--sf-accent': accent,
        '--sf-on-primary': onColor(primary),
        '--sf-on-accent': onColor(accent),
        '--sf-scale': String(FONT_SCALE[design.font_size] ?? 1),
        '--font-sans': `${font.family}, ${fallback}`,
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

    if (design.density !== 'comfortable') {
        vars['--spacing'] = SPACING[design.density];
    }

    if (design.radius !== 'theme') {
        const radius = RADIUS[design.radius];
        ['md', 'lg', 'xl', '2xl', '3xl'].forEach((size, i) => {
            vars[`--radius-${size}`] = `${radius.scale[i]}rem`;
        });
        vars['--sf-pill'] = radius.pill;
    }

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
    const { design, motion, layout, cards, footer } = config;

    return [
        'sf-root',
        'font-sans',
        `sf-theme-${config.theme}`,
        `sf-btnstyle-${design.button_style}`,
        design.button_shape !== 'theme' ? `sf-btnshape-${design.button_shape}` : '',
        `sf-reveal-${motion.reveal}`,
        `sf-speed-${motion.speed}`,
        `sf-cardhover-${motion.card_hover}`,
        motion.button_hover !== 'none' ? `sf-bhover-${motion.button_hover}` : '',
        motion.hero !== 'none' ? `sf-heromotion-${motion.hero}` : '',
        `sf-width-${layout.width}`,
        `sf-cols-${layout.columns}`,
        `sf-herosize-${layout.hero_height}`,
        layout.hero_align === 'center' ? 'sf-heroalign-center' : '',
        `sf-title-${layout.section_title}`,
        `sf-ratio-${cards.image_ratio}`,
        `sf-cardstyle-${cards.style}`,
        cards.show_category ? '' : 'sf-hide-category',
        cards.show_badges ? '' : 'sf-hide-badges',
        cards.show_compare_price ? '' : 'sf-hide-compare',
        `sf-footer-${footer.style}`,
        dark ? 'dark' : '',
    ].filter(Boolean);
}

/** Inline style of the hero block when a banner image is set. */
export function heroImageStyle(url: string | null | undefined): Record<string, string> {
    return url ? { '--sf-hero-image': `url(${JSON.stringify(url)})` } : {};
}

const GRADIENT_ANGLES: Record<GradientDirection, string> = { diagonal: '135deg', horizontal: '90deg', vertical: '180deg' };

/** Average of two #rrggbb colors, used to pick readable text over a gradient. */
function midColor(a: string, b: string): string {
    const parse = (hex: string) => {
        const n = Number.parseInt(hex.replace('#', ''), 16);
        return Number.isNaN(n) ? [255, 255, 255] : [(n >> 16) & 255, (n >> 8) & 255, n & 255];
    };
    const [pa, pb] = [parse(a), parse(b)];

    return `#${pa.map((c, i) => Math.round((c + pb[i]!) / 2).toString(16).padStart(2, '0')).join('')}`;
}

/**
 * Classes and inline style of the home hero for the chosen background.
 * "solid" (and "image" without an uploaded banner) leaves the theme's own hero look untouched.
 */
export function heroBackground(
    hero: StorefrontConfig['home']['hero'],
    primary: string,
    accent: string,
    bannerUrl: string | null | undefined,
): { classes: string[]; style: Record<string, string> } {
    if (hero.background === 'image' && bannerUrl) {
        return { classes: ['sf-hero-image', hero.overlay ? '' : 'sf-hero-clear'], style: heroImageStyle(bannerUrl) };
    }

    if (hero.background === 'gradient') {
        const from = hero.gradient.from || primary;
        const to = hero.gradient.to || accent || DEFAULT_ACCENT;

        return {
            classes: ['sf-hero-gradient'],
            style: {
                '--sf-hero-gradient': `linear-gradient(${GRADIENT_ANGLES[hero.gradient.direction] ?? '135deg'}, ${from}, ${to})`,
                '--sf-hero-ink': onColor(midColor(from, to)),
            },
        };
    }

    return { classes: [], style: {} };
}

export interface Preset {
    key: string;
    name: string;
    description: string;
    theme: StorefrontThemeName;
    primary: string;
    accent: string;
    color_mode: ColorMode;
    design: DesignConfig;
    header: HeaderConfig;
    home: {
        hero: boolean;
        categories: boolean;
        sections: Partial<Record<'best_sellers' | 'most_visited' | 'new_arrivals' | 'on_sale', boolean>>;
    };
    product: Partial<Record<'recommended' | 'most_visited' | 'new_arrivals', boolean>>;
}

const header = (over: Partial<HeaderConfig> = {}): HeaderConfig => ({
    sticky: true,
    style: 'surface',
    show_name: true,
    show_tagline: true,
    show_search: true,
    ...over,
});

const design = (over: Partial<DesignConfig> = {}): DesignConfig => ({
    font: 'cairo',
    font_size: 'md',
    radius: 'theme',
    density: 'comfortable',
    button_style: 'solid',
    button_shape: 'theme',
    ...over,
});

/** Complete starting points: each one sets theme, colors, typography, header and which sections show. */
export const PRESETS: Preset[] = [
    {
        key: 'classic',
        name: 'الافتراضي',
        description: 'الشكل الأصلي: ألوان سماوي وماجنتا وزوايا ناعمة.',
        theme: 'radius',
        primary: '#00aeef',
        accent: '#ec008c',
        color_mode: 'both',
        design: design(),
        header: header(),
        home: { hero: true, categories: true, sections: { best_sellers: false, most_visited: false, new_arrivals: false, on_sale: false } },
        product: { recommended: true, most_visited: false, new_arrivals: false },
    },
    {
        key: 'fashion',
        name: 'أزياء راقية',
        description: 'أسود وذهبي بخط نسخ وأزرار بحدود فقط ومسافات واسعة.',
        theme: 'luxe',
        primary: '#b8892e',
        accent: '#111111',
        color_mode: 'light',
        design: design({ font: 'amiri', font_size: 'lg', density: 'spacious', button_style: 'outline', button_shape: 'square' }),
        header: header({ show_tagline: false }),
        home: { hero: true, categories: true, sections: { best_sellers: true, most_visited: false, new_arrivals: true, on_sale: false } },
        product: { recommended: true, most_visited: false, new_arrivals: true },
    },
    {
        key: 'tech',
        name: 'إلكترونيات وتقنية',
        description: 'زجاجي داكن بخط IBM Plex وأزرار متدرّجة.',
        theme: 'glass',
        primary: '#6366f1',
        accent: '#06b6d4',
        color_mode: 'dark',
        design: design({ font: 'ibm_plex', button_style: 'solid', radius: 'lg' }),
        header: header({ style: 'transparent' }),
        home: { hero: true, categories: true, sections: { best_sellers: true, most_visited: true, new_arrivals: false, on_sale: true } },
        product: { recommended: true, most_visited: true, new_arrivals: false },
    },
    {
        key: 'food',
        name: 'مطاعم ومأكولات',
        description: 'ألوان دافئة بطابع قديم وأزرار كبسولة وهيدر ملوّن.',
        theme: 'retro',
        primary: '#d9480f',
        accent: '#2f9e44',
        color_mode: 'light',
        design: design({ font: 'changa', radius: 'md', button_shape: 'pill' }),
        header: header({ style: 'primary' }),
        home: { hero: true, categories: true, sections: { best_sellers: true, most_visited: false, new_arrivals: true, on_sale: false } },
        product: { recommended: true, most_visited: false, new_arrivals: false },
    },
    {
        key: 'gifts',
        name: 'هدايا وورود',
        description: 'وردي وبنفسجي بخط Almarai وأزرار هادئة وحواف دائرية.',
        theme: 'radius',
        primary: '#ec4899',
        accent: '#8b5cf6',
        color_mode: 'light',
        design: design({ font: 'almarai', density: 'spacious', radius: 'xl', button_style: 'soft', button_shape: 'pill' }),
        header: header({ style: 'transparent' }),
        home: { hero: true, categories: true, sections: { best_sellers: false, most_visited: false, new_arrivals: true, on_sale: true } },
        product: { recommended: true, most_visited: false, new_arrivals: true },
    },
    {
        key: 'home',
        name: 'ديكور ومنزل',
        description: 'بسيط وهادئ بخط Tajawal ومسافات واسعة وحدود رفيعة.',
        theme: 'minimal',
        primary: '#92400e',
        accent: '#0f766e',
        color_mode: 'light',
        design: design({ font: 'tajawal', density: 'spacious', button_style: 'outline', button_shape: 'square' }),
        header: header({ sticky: false, show_tagline: false }),
        home: { hero: true, categories: true, sections: { best_sellers: true, most_visited: false, new_arrivals: true, on_sale: false } },
        product: { recommended: true, most_visited: false, new_arrivals: false },
    },
    {
        key: 'beauty',
        name: 'جمال وعناية',
        description: 'ملمس ناعم (Neo) بألوان فوشيا وأزرار هادئة.',
        theme: 'neo',
        primary: '#c026d3',
        accent: '#f472b6',
        color_mode: 'light',
        design: design({ font: 'cairo', radius: 'lg', button_style: 'soft', density: 'spacious' }),
        header: header(),
        home: { hero: true, categories: true, sections: { best_sellers: true, most_visited: true, new_arrivals: false, on_sale: false } },
        product: { recommended: true, most_visited: true, new_arrivals: false },
    },
    {
        key: 'street',
        name: 'ستريت وجريء',
        description: 'أصفر وأسود بحدود سميكة وبدون استدارة ومسافات مضغوطة.',
        theme: 'brutal',
        primary: '#facc15',
        accent: '#111111',
        color_mode: 'light',
        design: design({ font: 'changa', radius: 'none', density: 'compact', button_shape: 'square' }),
        header: header({ style: 'primary' }),
        home: { hero: true, categories: true, sections: { best_sellers: true, most_visited: false, new_arrivals: true, on_sale: true } },
        product: { recommended: true, most_visited: false, new_arrivals: true },
    },
];

const emptyPalette = (): Palette => ({ background: null, surface: null, text: null });

interface PresetFx {
    motion?: Partial<MotionConfig>;
    layout?: Partial<LayoutConfig>;
    cards?: Partial<CardsConfig>;
    footer?: Partial<FooterConfig>;
    product_page?: Partial<ProductPageConfig>;
}

/** Motion, layout, card and footer choices per preset (anything not listed stays at its default). */
const PRESET_FX: Record<string, PresetFx> = {
    fashion: {
        motion: { reveal: 'fade', speed: 'slow', card_hover: 'zoom' },
        layout: { section_title: 'center', hero_align: 'center', width: 'wide', columns: 3 },
        cards: { image_ratio: 'portrait', style: 'flat' },
        footer: { style: 'dark' },
        product_page: { thumbs: 'side', image_ratio: 'portrait', zoom: 'hover', sticky_gallery: true, enter: 'fade', image_change: 'fade', show_share: true },
    },
    tech: {
        motion: { reveal: 'rise', card_hover: 'glow', button_hover: 'glow' },
        cards: { style: 'shadow' },
        footer: { style: 'dark' },
        product_page: { zoom: 'lightbox', enter: 'rise', image_change: 'slide', cart_feedback: 'fly', show_trust: true, sticky_bar: true, price_flash: true },
    },
    food: {
        motion: { reveal: 'rise', card_hover: 'lift', button_hover: 'grow' },
        layout: { section_title: 'underline', hero_height: 'tall' },
        cards: { image_ratio: 'landscape', style: 'shadow' },
        footer: { style: 'primary' },
        product_page: { image_ratio: 'landscape', enter: 'rise', cart_feedback: 'pop', show_trust: true, sticky_bar: true },
    },
    gifts: {
        motion: { reveal: 'zoom', speed: 'slow', card_hover: 'lift', button_hover: 'grow' },
        layout: { section_title: 'center', hero_align: 'center', columns: 3 },
        cards: { style: 'shadow' },
        product_page: { enter: 'zoom', image_change: 'zoom', cart_feedback: 'fly', show_share: true },
    },
    home: {
        motion: { reveal: 'fade', card_hover: 'zoom' },
        layout: { section_title: 'plain', width: 'wide', columns: 3 },
        cards: { image_ratio: 'landscape', style: 'flat' },
        product_page: { thumbs: 'side', image_ratio: 'landscape', zoom: 'lightbox', enter: 'fade', image_change: 'fade' },
    },
    beauty: {
        motion: { reveal: 'rise', card_hover: 'lift', button_hover: 'lift' },
        layout: { section_title: 'center', hero_align: 'center' },
        cards: { image_ratio: 'portrait', style: 'shadow' },
        product_page: { image_ratio: 'portrait', zoom: 'hover', enter: 'rise', image_change: 'fade', cart_feedback: 'pop', show_trust: true },
    },
    street: {
        motion: { speed: 'fast', card_hover: 'lift', button_hover: 'grow' },
        layout: { hero_height: 'tall', columns: 5 },
        footer: { style: 'dark' },
        product_page: { enter: 'rise', image_change: 'slide', cart_feedback: 'pop', sticky_bar: true },
    },
};

export const FX_DEFAULTS = {
    motion: { reveal: 'none', speed: 'normal', card_hover: 'shadow', button_hover: 'none', hero: 'none' } as MotionConfig,
    layout: { width: 'normal', columns: 4, hero_height: 'normal', hero_align: 'start', section_title: 'bar' } as LayoutConfig,
    cards: { image_ratio: 'square', style: 'border', show_category: true, show_badges: true, show_compare_price: true } as CardsConfig,
    footer: { style: 'surface', show_contact: true } as Pick<FooterConfig, 'style' | 'show_contact'>,
    product_page: {
        thumbs: 'below',
        gallery_side: 'start',
        image_ratio: 'square',
        zoom: 'none',
        sticky_gallery: false,
        show_breadcrumb: true,
        show_category: true,
        show_sku: true,
        show_stock: true,
        show_share: false,
        show_trust: false,
        show_buy_now: false,
        sticky_bar: false,
        enter: 'none',
        image_change: 'none',
        cart_feedback: 'none',
        price_flash: false,
    } as ProductPageConfig,
};

/** Applies a preset onto a config; texts, images and the product grid size are left alone. */
export function applyPreset(config: StorefrontConfig, preset: Preset): StorefrontConfig {
    const next: StorefrontConfig = JSON.parse(JSON.stringify(config));

    next.theme = preset.theme;
    next.color_mode = preset.color_mode;
    next.colors = { accent: preset.accent, light: emptyPalette(), dark: emptyPalette() };
    next.design = { ...preset.design };
    next.header = { ...preset.header };
    const fx = PRESET_FX[preset.key] ?? {};
    next.motion = { ...FX_DEFAULTS.motion, ...fx.motion };
    next.layout = { ...FX_DEFAULTS.layout, ...fx.layout };
    next.cards = { ...FX_DEFAULTS.cards, ...fx.cards };
    next.footer = { ...next.footer, ...FX_DEFAULTS.footer, ...fx.footer };
    next.product_page = { ...FX_DEFAULTS.product_page, ...fx.product_page };
    next.home.hero.enabled = preset.home.hero;
    next.home.categories.enabled = preset.home.categories;

    for (const [key, enabled] of Object.entries(preset.home.sections)) {
        next.home.sections[key as keyof typeof next.home.sections].enabled = !!enabled;
    }
    for (const [key, enabled] of Object.entries(preset.product)) {
        next.product[key as keyof typeof next.product].enabled = !!enabled;
    }

    return next;
}
