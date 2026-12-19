/** @type {import('tailwindcss').Config} */
module.exports = {
    theme: {
        extend: {
            fontFamily: {
                sans: ['var(--free-library-font-body, Lato, sans-serif)'],
                heading: ['Instrument Sans', 'sans-serif'],
            },
        },
    },
    plugins: [require('@tailwindcss/typography')],
};
