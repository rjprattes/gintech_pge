const path = require('path');

/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    path.join(__dirname, 'src/**/*.{html,ts}').replace(/\\/g, '/'),
  ],
  theme: {
    extend: {
      colors: {
        pge: {
          navy: 'rgb(var(--pge-navy) / <alpha-value>)',
          navyLight: 'rgb(var(--pge-navy-light) / <alpha-value>)',
          primary: 'rgb(var(--pge-primary) / <alpha-value>)',
          primaryDark: 'rgb(var(--pge-primary-dark) / <alpha-value>)',
          thead: 'rgb(var(--pge-thead) / <alpha-value>)',
          rose: 'rgb(var(--pge-rose) / <alpha-value>)',
          roseDark: 'rgb(var(--pge-rose-dark) / <alpha-value>)',
          roseSoft: 'rgb(var(--pge-rose-soft) / <alpha-value>)',
          accent: 'rgb(var(--pge-accent) / <alpha-value>)',
          soft: 'rgb(var(--pge-soft) / <alpha-value>)',
          bg: 'rgb(var(--pge-bg) / <alpha-value>)',
          border: 'rgb(var(--pge-border) / <alpha-value>)',
          ink: 'rgb(var(--pge-ink) / <alpha-value>)',
        },
        es: {
          blue: '#0072BC',
          pink: '#F49AC1',
          green: '#00A651',
        },
      },
      fontFamily: {
        sans: ['"Segoe UI"', '"Helvetica Neue"', 'Arial', 'sans-serif'],
      },
    },
  },
  plugins: [],
};
