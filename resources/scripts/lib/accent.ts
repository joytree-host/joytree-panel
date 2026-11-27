/**
 * Turns one accent colour chosen for a server into the whole set of --jt-accent-* and --jt-btn-primary-* variables
 * that joytree-theme.css defines, for either theme. Pure functions so they are easy to test.
 */
export type Rgb = [number, number, number];
export type ThemeName = 'light' | 'dark';

export const HEX_COLOR = /^#[0-9a-f]{6}$/i;

export const hexToRgb = (hex: string): Rgb => [
    parseInt(hex.slice(1, 3), 16),
    parseInt(hex.slice(3, 5), 16),
    parseInt(hex.slice(5, 7), 16),
];

export const rgbToHex = ([r, g, b]: Rgb): string =>
    '#' +
    [r, g, b]
        .map((v) =>
            Math.round(Math.max(0, Math.min(255, v)))
                .toString(16)
                .padStart(2, '0')
        )
        .join('');

/** Moves a colour towards white (amount > 0) or black (amount < 0), 0..1. */
export const shade = (rgb: Rgb, amount: number): Rgb => {
    const target = amount >= 0 ? 255 : 0;
    const t = Math.abs(amount);
    return rgb.map((v) => v + (target - v) * t) as Rgb;
};

/** WCAG relative luminance, 0 (black) .. 1 (white). */
export const luminance = ([r, g, b]: Rgb): number => {
    const lin = (v: number) => {
        const c = v / 255;
        return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
    };
    return 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
};

export const contrast = (a: Rgb, b: Rgb): number => {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
};

/** Text colour (dark or white) that is readable on top of the given background. */
export const readableOn = (bg: Rgb): string => (contrast(bg, [255, 255, 255]) >= 3.5 ? '#ffffff' : '#04130c');

const triplet = (rgb: Rgb) => rgb.map((v) => Math.round(v)).join(' ');

export const accentVariables = (hex: string, theme: ThemeName): Record<string, string> => {
    if (!HEX_COLOR.test(hex)) return {};
    let base = hexToRgb(hex);

    if (theme === 'light') {
        // on a white page the accent is used for links and outlines too, so keep it dark enough to read
        for (let i = 0; i < 8 && contrast(base, [255, 255, 255]) < 3; i++) base = shade(base, -0.1);
    }

    const vars: Record<string, string> = {};
    const set = (step: number, rgb: Rgb) => (vars[`--jt-accent-${step}`] = triplet(rgb));

    if (theme === 'dark') {
        set(50, shade(base, 0.92));
        set(100, shade(base, 0.82));
        set(200, shade(base, 0.65));
        set(300, shade(base, 0.45));
        set(400, shade(base, 0.25));
        set(500, shade(base, 0.08));
        set(600, base);
    } else {
        // in the light theme 50-200 are the pale tints used as text on top of the accent
        set(50, [255, 255, 255]);
        set(100, shade(base, 0.9));
        set(200, shade(base, 0.75));
        [300, 400, 500, 600].forEach((step) => set(step, base));
    }
    set(700, shade(base, -0.15));
    set(800, shade(base, -0.3));
    set(900, shade(base, -0.45));

    const hover = theme === 'dark' ? shade(base, 0.12) : shade(base, -0.15);
    vars['--jt-btn-primary-bg'] = rgbToHex(base);
    vars['--jt-btn-primary-hover'] = rgbToHex(hover);
    vars['--jt-btn-primary-border'] = theme === 'dark' ? 'rgba(240, 246, 252, 0.1)' : rgbToHex(base);
    vars['--jt-btn-primary-fg'] = readableOn(base);
    vars['--jt-link'] = rgbToHex(theme === 'dark' ? shade(base, 0.25) : base);

    return vars;
};
