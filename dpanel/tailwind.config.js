import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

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

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            colors: themeColors,
            fontFamily: {
                sans: ['var(--dp-font-sans, Figtree)', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
