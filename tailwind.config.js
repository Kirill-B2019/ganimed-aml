/* | KB @CerberRus00 - Nexus Invest Team */
import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Manrope', ...defaultTheme.fontFamily.sans],
                mono: ['ui-monospace', 'SFMono-Regular', 'Menlo', 'Consolas', ...defaultTheme.fontFamily.mono],
            },
            colors: {
                ink: 'rgb(var(--ink-rgb) / <alpha-value>)',
                charcoal: 'rgb(var(--charcoal-rgb) / <alpha-value>)',
                elevated: 'rgb(var(--elevated-rgb) / <alpha-value>)',
                lime: 'rgb(var(--lime-rgb) / <alpha-value>)',
                'lime-hover': 'rgb(var(--lime-hover-rgb) / <alpha-value>)',
                olive: 'rgb(var(--olive-rgb) / <alpha-value>)',
                mist: 'rgb(var(--mist-rgb) / <alpha-value>)',
                muted: 'rgb(var(--muted-rgb) / <alpha-value>)',
                muted3: 'rgb(var(--muted3-rgb) / <alpha-value>)',
                muted4: 'rgb(var(--muted4-rgb) / <alpha-value>)',
                teal: 'rgb(var(--teal-rgb) / <alpha-value>)',
                purple: 'rgb(var(--purple-rgb) / <alpha-value>)',
                sky: 'rgb(var(--sky-rgb) / <alpha-value>)',
                amber: 'rgb(var(--amber-rgb) / <alpha-value>)',
                rose: 'rgb(var(--rose-rgb) / <alpha-value>)',
                line: 'var(--line)',
                line2: 'var(--line2)',
            },
            borderRadius: {
                sm: 'var(--r-sm)',
                md: 'var(--r-md)',
                lg: 'var(--r-lg)',
                xl: 'var(--r-xl)',
            },
            boxShadow: {
                nexus: 'var(--shadow)',
            },
            maxWidth: {
                page: '80rem',
            },
        },
    },

    plugins: [forms],
};
