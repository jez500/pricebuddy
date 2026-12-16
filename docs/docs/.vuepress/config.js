import { defaultTheme } from '@vuepress/theme-default'
import { defineUserConfig } from 'vuepress/cli'
import { viteBundler } from '@vuepress/bundler-vite'
import { googleTagManagerPlugin } from '@vuepress/plugin-google-tag-manager'
import { searchPlugin } from '@vuepress/plugin-search'

export default defineUserConfig({
    lang: 'en-US',

    title: 'PriceBuddy Documentation',
    description: 'A dollar saved is a dollar earned',

    theme: defaultTheme({
        logo: {light: '/logo-light.svg', dark: '/logo-dark.svg'},
        // The navbar shows only the logo. The page title keeps the site title.
        siteTitle: false,

        navbar: [
            {link: '/installation', text: 'Docs'},
            {link: '/features', text: 'Features'},
            {link: '/support-project', text: 'Support'},
            {link: 'https://github.com/jez500/pricebuddy', text: 'Github'},
        ],

        sidebar: [
            '/',
            '/installation',
            {
                text: 'Stores',
                link: '/stores',
                items: ['/store-recipes'],
            },
            '/products',
            '/product-sources',
            '/tags',
            '/settings',
            '/users',
            '/api',
            '/cli',
            '/browser-extension',
            '/home-assistant',
            '/advanced',
            '/log-messages',
            '/development',
            '/faqs',
        ],
    }),

    bundler: viteBundler({
        viteOptions: {
            ssr: {
                // The default theme imports @vuepress/theme-helper, which imports the
                // virtual @internal modules. Bundle it, so the server render can find them.
                noExternal: ['@vuepress/theme-helper'],
            },
        },
    }),

    plugins: [
        googleTagManagerPlugin({
            id: 'GTM-KNMBZRWX',
        }),
        searchPlugin({
            //
        })
    ],
})
