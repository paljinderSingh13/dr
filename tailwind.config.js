import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
        './index.html',
        './src/**/*.{vue,js,ts,jsx,tsx}', 
        './resources/**/*.vue', './resources/**/*.js'
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
             colors: {
                primary: '#0C1B3A', // your bright blue
                secondary: '#0C1B3A', // your navy blue
            },
        },
    },

    plugins: [forms],
};
