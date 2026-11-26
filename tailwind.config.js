const colors = require('tailwindcss/colors');

/*
 * Joytree theme: every grey and every accent colour is a CSS variable (space separated r g b), defined once in
 * public/themes/pterodactyl/css/joytree-theme.css for both the light and the dark GitHub style theme. The variables
 * swap with <html data-theme="light|dark">, so no component needs to know which theme is active.
 */
const v = name => ({ opacityVariable, opacityValue }) => {
    // function form (instead of "<alpha-value>") so twin.macro, which compiles tw`` to CSS objects, resolves it too
    if (opacityValue !== undefined) return `rgb(var(--jt-${name}) / ${opacityValue})`;
    if (opacityVariable !== undefined) return `rgb(var(--jt-${name}) / var(${opacityVariable}, 1))`;
    return `rgb(var(--jt-${name}))`;
};
const scale = (prefix, steps) => Object.fromEntries(steps.map(n => [n, v(`${prefix}-${n}`)]));

const gray = scale('gray', [50, 100, 200, 300, 400, 500, 600, 700, 800, 900]);
const accent = scale('accent', [50, 100, 200, 300, 400, 500, 600, 700, 800, 900]);

module.exports = {
    content: [
        './resources/scripts/**/*.{js,ts,tsx}',
    ],
    theme: {
        extend: {
            fontFamily: {
                header: ['"IBM Plex Sans"', '"Roboto"', 'system-ui', 'sans-serif'],
            },
            colors: {
                black: '#010409',
                // "primary" and "neutral" are deprecated, prefer the use of "blue" and "gray"
                // in new code.
                primary: accent,
                blue: accent,
                gray: gray,
                neutral: gray,
                cyan: colors.cyan,
            },
            fontSize: {
                '2xs': '0.625rem',
            },
            transitionDuration: {
                250: '250ms',
            },
            borderColor: theme => ({
                default: theme('colors.neutral.400', 'currentColor'),
            }),
        },
    },
    plugins: [
        require('@tailwindcss/line-clamp'),
        require('@tailwindcss/forms')({
            strategy: 'class',
        }),
    ]
};
