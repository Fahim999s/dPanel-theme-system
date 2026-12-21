import dpanelPreset from '../_kit/tailwind-preset.js';

/** @type {import('tailwindcss').Config} */
export default {
    presets: [dpanelPreset],
    content: [
        './src/**/*.{vue,js,ts}',
    ],
};
