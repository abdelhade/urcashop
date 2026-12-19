/**
 * CMYK brand palette (screen-safe values).
 * Keep in sync with the --color-c/m/y/k-* tokens in resources/css/app.css.
 */
export const CMYK = {
    cyan: '#00aeef',
    magenta: '#ec008c',
    yellow: '#ffd500',
    black: '#231f20',
} as const;

export const CMYK_SERIES = [CMYK.cyan, CMYK.magenta, CMYK.yellow, '#6b6b73', '#5ccaf6', '#f55fb0', '#ffec4d', '#5f5f66'];
