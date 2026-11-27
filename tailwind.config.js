/** @type {import('tailwindcss').Config} */
module.exports = {
    content: [
        "./assets/**/*.js",
        "./templates/**/*.html.twig",
        "./src/Twig/Components/**/*.php",
    ],
    theme: {
        extend: {
            colors: {
                // Graphite redesign tokens (CSS variables in app.css, see /styleguide)
                mm: {
                    bg:              'rgb(var(--mm-bg) / <alpha-value>)',
                    side:            'rgb(var(--mm-side) / <alpha-value>)',
                    surface:         'rgb(var(--mm-surface) / <alpha-value>)',
                    'surface-2':     'rgb(var(--mm-surface-2) / <alpha-value>)',
                    alt:             'rgb(var(--mm-alt) / <alpha-value>)',
                    border:          'rgb(var(--mm-border) / <alpha-value>)',
                    'border-strong': 'rgb(var(--mm-border-strong) / <alpha-value>)',
                    grid:            'rgb(var(--mm-grid) / <alpha-value>)',
                    text:            'rgb(var(--mm-text) / <alpha-value>)',
                    muted:           'rgb(var(--mm-muted) / <alpha-value>)',
                    accent:          'rgb(var(--mm-accent) / <alpha-value>)',
                    'on-accent':     'rgb(var(--mm-on-accent) / <alpha-value>)',
                    income:          'rgb(var(--mm-income) / <alpha-value>)',
                    warn:            'rgb(var(--mm-warn) / <alpha-value>)',
                    danger:          'rgb(var(--mm-danger) / <alpha-value>)',
                    regex:           'rgb(var(--mm-regex) / <alpha-value>)',
                    scrim:           'rgb(var(--mm-scrim) / <alpha-value>)',
                },
                // 12-bit rainbow (iamkate.com/data/12-bit-rainbow) for category groups and charts
                rainbow: {
                    1: '#881177', 2: '#aa3355', 3: '#cc6666', 4: '#ee9944', 5: '#eedd00', 6: '#99dd55',
                    7: '#44dd88', 8: '#22ccbb', 9: '#00bbcc', 10: '#0099cc', 11: '#3366bb', 12: '#663399',
                },
            },
            fontFamily: {
                sans: ['Inter', 'sans-serif'],
                mono: ['"JetBrains Mono"', 'monospace'],
                // Graphite names: ui for text, num for figures, dates and codes
                ui:   ['Inter', 'sans-serif'],
                num:  ['"JetBrains Mono"', 'monospace'],
            },
            // Extra steps used by the Graphite tokens (bg-mm-accent/15, border-mm-income/45)
            opacity: {
                15: '0.15',
                45: '0.45',
            },
            aria: {
                busy: 'busy="true"',
            },
        },
    },
    plugins: [],
}
