/**
 * Shared Tailwind CSS v3 preset for uploadable dPanel themes.
 *
 * - Maps all 16 panel colour scales to dPanel's `--dp-*` CSS custom properties
 *   so utility classes inside custom Vue layouts stay in sync with `theme.css`.
 * - Disables Tailwind's Preflight reset (`preflight: false`) because dPanel's
 *   main stylesheet already ships Preflight and `@tailwindcss/forms`.
 */
const TOKEN_SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];
const TOKEN_PALETTES = [
    'slate', 'gray', 'blue', 'indigo', 'violet', 'purple', 'sky', 'cyan',
    'teal', 'emerald', 'green', 'amber', 'orange', 'red', 'rose', 'pink',
];

const cssVarScale = (name) => Object.fromEntries(
    TOKEN_SHADES.map((shade) => [shade, `rgb(var(--dp-${name}-${shade}) / <alpha-value>)`]),
);

const themeColors = Object.fromEntries(
    TOKEN_PALETTES.map((name) => [name, cssVarScale(name)]),
);

export default {
    darkMode: 'class',
    corePlugins: {
        preflight: false,
    },
    theme: {
        extend: {
            colors: themeColors,
            fontFamily: {
                sans: ['var(--dp-font-sans, Figtree)', 'ui-sans-serif', 'system-ui', 'sans-serif'],
            },
        },
    },
};
