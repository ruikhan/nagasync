import forms from '@tailwindcss/forms';
import defaultTheme from 'tailwindcss/defaultTheme';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: [
                    '-apple-system',
                    'BlinkMacSystemFont',
                    '"SF Pro Display"',
                    '"SF Pro Text"',
                    'Inter',
                    'Figtree',
                    ...defaultTheme.fontFamily.sans,
                ],
            },
            colors: {
                ns: {
                    navy: '#1e1f4b',
                    canvas: '#f5f6fc',
                    ink: '#16162e',
                    mist: '#ebeef9',
                    coral: '#dd6161',
                    mauve: '#b95f7b',
                    plum: '#945d97',
                    violet: '#825ca7',
                    lilac: '#6f5bb2',
                    royal: '#4a59d0',
                    cobalt: '#2957ea',
                    orange: '#dd6161',
                    teal: '#4a59d0',
                },
            },
            boxShadow: {
                card: '0 1px 2px rgba(22,22,46,.04), 0 14px 34px -12px rgba(41,87,234,.11)',
                'mac-window': '0 24px 64px -20px rgba(22, 22, 46, 0.18), 0 0 0 1px rgba(255, 255, 255, 0.72) inset',
                'mac-sheet': '0 32px 84px -20px rgba(15, 18, 40, 0.36), 0 0 0 1px rgba(255, 255, 255, 0.75) inset',
            },
            keyframes: {
                'fade-in': {
                    from: { opacity: '0', transform: 'translate3d(0, 12px, 0) scale(0.988)' },
                    to: { opacity: '1', transform: 'translate3d(0, 0, 0) scale(1)' },
                },
                'float-slow': {
                    '0%, 100%': { transform: 'translate3d(0, 0, 0) scale(1)' },
                    '50%': { transform: 'translate3d(0, -16px, 0) scale(1.035)' },
                },
            },
            animation: {
                'fade-in': 'fade-in 0.45s cubic-bezier(0.22, 1, 0.36, 1) both',
                'float-slow': 'float-slow 10s ease-in-out infinite',
            },
        },
    },

    plugins: [forms],
};
