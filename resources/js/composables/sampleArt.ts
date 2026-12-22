/**
 * Self-contained sample artwork (SVG data URIs) for theme and preset previews.
 * Colors follow the previewed palette, so every preview looks like its own store.
 */

export type ProductKind = 'shirt' | 'headphones' | 'bag' | 'watch' | 'cake' | 'vase' | 'bottle' | 'sneaker';

export interface Motif {
    products: [ProductKind, ProductKind];
    banner: ProductKind;
}

export const MOTIFS: Record<string, Motif> = {
    classic: { products: ['shirt', 'headphones'], banner: 'bag' },
    fashion: { products: ['shirt', 'bag'], banner: 'shirt' },
    tech: { products: ['headphones', 'watch'], banner: 'headphones' },
    food: { products: ['cake', 'bottle'], banner: 'cake' },
    gifts: { products: ['vase', 'cake'], banner: 'vase' },
    home: { products: ['vase', 'bottle'], banner: 'vase' },
    beauty: { products: ['bottle', 'bag'], banner: 'bottle' },
    street: { products: ['sneaker', 'shirt'], banner: 'sneaker' },
};

export const PRODUCT_NAMES: Record<ProductKind, string> = {
    shirt: 'قميص قطن كلاسيك',
    headphones: 'سماعة لاسلكية',
    bag: 'حقيبة جلد يدوية',
    watch: 'ساعة ذكية',
    cake: 'كيكة الشوكولاتة',
    vase: 'مزهرية سيراميك',
    bottle: 'زجاجة عناية فاخرة',
    sneaker: 'حذاء رياضي',
};

const svgUri = (svg: string) => `data:image/svg+xml;utf8,${encodeURIComponent(svg)}`;

function rgb(hex: string): [number, number, number] {
    const clean = /^#[0-9a-f]{6}$/i.test(hex) ? hex.slice(1) : '00aeef';

    return [0, 2, 4].map((i) => parseInt(clean.slice(i, i + 2), 16)) as [number, number, number];
}

/** Mixes `hex` with white (positive amount) or black (negative amount). */
function shade(hex: string, amount: number): string {
    const target = amount >= 0 ? 255 : 0;
    const k = Math.abs(amount);

    return `#${rgb(hex)
        .map((c) => Math.round(c + (target - c) * k).toString(16).padStart(2, '0'))
        .join('')}`;
}

/** Icon drawn in a 200x200 box. */
function icon(kind: ProductKind, main: string, alt: string, ink: string): string {
    switch (kind) {
        case 'shirt':
            return `<path d="M62 46 90 36q10 14 20 0l28 10 30 34-22 16-12-10v74H66V86L54 96 32 80z" fill="${main}"/><path d="M90 36q10 14 20 0" fill="none" stroke="${ink}" stroke-opacity=".25" stroke-width="4"/><rect x="88" y="110" width="24" height="24" rx="4" fill="${alt}" fill-opacity=".85"/>`;
        case 'headphones':
            return `<path d="M48 112v-12a52 52 0 0 1 104 0v12" fill="none" stroke="${main}" stroke-width="12" stroke-linecap="round"/><rect x="36" y="106" width="32" height="56" rx="14" fill="${alt}"/><rect x="132" y="106" width="32" height="56" rx="14" fill="${alt}"/><rect x="42" y="118" width="12" height="32" rx="6" fill="${main}" fill-opacity=".55"/><rect x="146" y="118" width="12" height="32" rx="6" fill="${main}" fill-opacity=".55"/>`;
        case 'bag':
            return `<path d="M72 78V66a28 28 0 0 1 56 0v12" fill="none" stroke="${alt}" stroke-width="10" stroke-linecap="round"/><path d="M44 78h112l10 84a8 8 0 0 1-8 9H42a8 8 0 0 1-8-9z" fill="${main}"/><rect x="88" y="104" width="24" height="16" rx="4" fill="${alt}"/>`;
        case 'watch':
            return `<rect x="76" y="20" width="48" height="160" rx="16" fill="${alt}" fill-opacity=".7"/><rect x="54" y="62" width="92" height="92" rx="26" fill="${main}"/><rect x="64" y="72" width="72" height="72" rx="18" fill="${ink}" fill-opacity=".85"/><path d="M100 88v22l16 10" fill="none" stroke="#fff" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/><rect x="146" y="98" width="8" height="18" rx="3" fill="${alt}"/>`;
        case 'cake':
            return `<ellipse cx="100" cy="164" rx="64" ry="12" fill="${ink}" fill-opacity=".12"/><rect x="42" y="108" width="116" height="52" rx="10" fill="${main}"/><rect x="54" y="72" width="92" height="42" rx="10" fill="${alt}"/><path d="M42 118q15 14 29 0t29 0 29 0 29 0" fill="none" stroke="#fff" stroke-opacity=".85" stroke-width="8" stroke-linecap="round"/><circle cx="100" cy="60" r="10" fill="${main}"/><rect x="98" y="40" width="4" height="14" rx="2" fill="${ink}" fill-opacity=".55"/>`;
        case 'vase':
            return `<path d="M82 30h36v26c0 14 32 24 32 62 0 30-18 46-50 46s-50-16-50-46c0-38 32-48 32-62z" fill="${main}"/><path d="M100 30c-14-24-34-22-34-8 0 12 18 12 34 8zM100 30c14-24 34-22 34-8 0 12-18 12-34 8z" fill="${alt}"/><rect x="74" y="98" width="52" height="10" rx="5" fill="#fff" fill-opacity=".45"/>`;
        case 'bottle':
            return `<rect x="84" y="22" width="32" height="22" rx="6" fill="${alt}"/><rect x="92" y="42" width="16" height="16" fill="${main}" fill-opacity=".7"/><rect x="62" y="56" width="76" height="118" rx="22" fill="${main}"/><rect x="76" y="92" width="48" height="50" rx="8" fill="#fff" fill-opacity=".85"/><rect x="84" y="104" width="32" height="6" rx="3" fill="${alt}"/><rect x="84" y="118" width="22" height="6" rx="3" fill="${ink}" fill-opacity=".25"/>`;
        case 'sneaker':
            return `<path d="M26 130c0-14 8-20 18-22l22-6 16-30c4-8 14-8 20-2l12 14c12 8 30 12 46 16 12 3 18 10 18 22v8z" fill="${main}"/><rect x="22" y="132" width="164" height="22" rx="11" fill="${alt}"/><path d="M92 88l10 12m-4-20 10 12" stroke="#fff" stroke-width="5" stroke-linecap="round"/><path d="M40 122h60" stroke="#fff" stroke-opacity=".4" stroke-width="5" stroke-linecap="round"/>`;
    }
}

export function productArt(kind: ProductKind, primary: string, accent: string, dark = false): string {
    const bg = dark ? shade(primary, -0.72) : shade(primary, 0.9);
    const ink = dark ? '#ffffff' : '#141213';

    return svgUri(
        `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200"><rect width="200" height="200" fill="${bg}"/><circle cx="168" cy="34" r="46" fill="${accent}" fill-opacity=".16"/><circle cx="26" cy="176" r="38" fill="${primary}" fill-opacity=".14"/>${icon(kind, primary, accent, ink)}</svg>`,
    );
}

export function bannerArt(kind: ProductKind, primary: string, accent: string): string {
    const light = shade(primary, 0.25);
    const deep = shade(primary, -0.45);

    return svgUri(
        `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 300" preserveAspectRatio="xMidYMid slice"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${light}"/><stop offset="1" stop-color="${deep}"/></linearGradient></defs><rect width="800" height="300" fill="url(#g)"/><circle cx="90" cy="40" r="150" fill="${accent}" fill-opacity=".28"/><circle cx="700" cy="280" r="190" fill="#fff" fill-opacity=".1"/><path d="M0 250q200-70 400-20t400-40v110H0z" fill="#000" fill-opacity=".12"/><g transform="translate(60 20) scale(1.35)" opacity=".92">${icon(kind, '#ffffff', accent, '#141213')}</g></svg>`,
    );
}
