import defaultTheme from 'tailwindcss/defaultTheme'
import preset from './vendor/filament/support/tailwind.config.preset'

export default {
    presets: [preset],
    content: [
        './app/Filament/**/*.php',
        './resources/views/**/*.blade.php',
        './vendor/filament/**/*.blade.php',
    ],
    theme: {
        extend: {
            fontFamily: {
                // This build loads after Filament's CSS, so its preflight sets the font on <html>.
                // Use the panel font (Inter). Pages outside the panel have no --font-family.
                sans: ['var(--font-family, ui-sans-serif)', ...defaultTheme.fontFamily.sans],
            },
        },
    },
}
