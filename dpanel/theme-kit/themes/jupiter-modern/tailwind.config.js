import dpanelPreset from '../../tailwind-preset.js';

/** @type {import('tailwindcss').Config} */
export default {
    presets: [dpanelPreset],
    content: [
        './src/**/*.{vue,js,ts}',
    ],
};
