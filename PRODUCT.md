# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Shopper (every user).** Adds products, checks "is now a good time to buy, and where?", reads alerts, and compares stores. Uses the app daily or weekly, often on a phone.
- **Admin (usually the same person).** Configures stores and scraping, fixes broken scrapes, and sets notification channels, AI providers and currency. Uses the app occasionally, on a desktop, and is technical.
- Most users are technical home-lab users who self-host with Docker. An instance can have several user accounts, for example a household. Each user has their own products, tags, targets and notification preferences.

## Product Purpose

PriceBuddy is an open source, self-hosted price tracker. A user pastes product page URLs from online stores. PriceBuddy scrapes each page on a schedule, records the price and stock, and keeps a price history. It tells the user when to buy: at a target price, after a price drop, or when an item is back in stock.

Success means the user buys at a good price and knows the deal is real. The overhaul goals below define success for the interface.

## Positioning

- **Arbitrary stores, no per-store code.** PriceBuddy reads normal product pages through configurable scrape strategies (Schema.org, CSS, Regex, JSON path, XPath). Stores that integration-based trackers do not support still work.
- **Know when a deal is real.** The price history and the verdict show where today's price sits against the past, so fake "sales" are visible.
- **Compare what you would really pay.** Unit price compares pack sizes fairly. Store-level tax and shipping make the stored price the checkout price.
- **Your server, your data.** The watchlist, history and notification settings stay on the user's own server.

## Operating Context

- Runs in Docker on the user's server. The image includes the scheduler for price checks, history and notifications.
- The web app is the main control room. Other clients use the REST API: the PriceBuddy Companion browser extension (Track / Insights / Tune tabs) and the PriceBuddy CLI (which also exposes MCP). These clients are out of scope for web UI work, but a shared visual language helps.
- Notifications go through the app, email, Pushover, Gotify, Apprise, Telegram, Discord or ntfy.
- Optional integrations: a SearXNG instance for product search, and the user's own AI provider (OpenAI, Anthropic, Gemini or local Ollama). AI is off by default.

## Capabilities and Constraints

- **Stack (fixed):** Laravel 12, Filament v3.3 panel, Livewire 3, Alpine.js, Tailwind CSS 3.4 with the Filament preset, extra SCSS in `resources/scss/`, Heroicons, Chart.js 4 (Filament `ChartWidget` and the custom `pbChart` Alpine wrapper).
- **Shell decision (confirmed):** the shopper screens (dashboard, product page) stay inside the Filament panel as custom pages, widgets and Blade. There is no separate app shell.
- **Filament cost rules:** theme, config, render hooks and custom Blade are cheap. CSS overrides on `fi-*` classes are medium. Published vendor views and new copies of Filament internals are expensive and add Filament v4 upgrade risk. Avoid them.
- **Modes:** light, dark and system. Dark mode works on every screen and must stay.
- **Precompiled assets** in `public/js/filament` are not edited.
- **Core capabilities:** products with many URLs (listings), unit price via price factor and "Sold as", variants, price adjustments (tax and shipping), price history and aggregates, trend and verdict (great, good, average, pricey, wait, unknown), stock states (in stock, pre-order, back order, special order, out of stock, discontinued), alerts, tags, per-user dashboard customisation, store editor with Test and AI heal, product sources, multi-user accounts with roles, API keys, notification history, log messages.
- **Terminology:** see the glossary in `design-brief/BRIEF.md` section 9. Product, URL / listing, Store, Strategy, Product source, Variant, Tag, Price factor / unit price, Price adjustments, Aggregates, Trend, Verdict, Notification / alert, Self-healing, Scrape error.

## Brand Commitments

- **Name:** PriceBuddy. Logo assets: `public/images/logo-full.svg`, `public/images/icon.png`, docs logos `logo-light.svg` and `logo-dark.svg`.
- **Primary colour:** brand teal (the Filament primary slot).
- **Voice (confirmed):** the README voice. Plain, direct and honest, slightly dry. It names the real problem ("sales that are not really sales", "know when a deal is real") and avoids hype.

## Evidence on Hand

- `design-brief/BRIEF.md`: the full screen inventory, user flows, known UX problems and Filament limits.
- `design-brief/screenshots/`: 42 screenshots of the pre-overhaul app with real data (AUD prices from a local dev database).
- `docs/docs/*.md`: the user documentation. `docs/docs/.vuepress/public/screenshots/`: published screenshots.
- No testimonials, user counts, benchmarks or press exist in the repository. Do not invent them.

## Product Principles

1. **Answer "should I buy now, and where?" within 2 seconds** on the dashboard and the product page.
2. **Adding a product is fast and forgiving**, by URL or by search.
3. **Store and scrape configuration is approachable**, although it stays technical.
4. **One visual language, one meaning per colour.** Price trend, deal verdict, stock status and system health each get a distinct, consistent colour meaning.
5. **The phone experience is first-class**, not a squeezed desktop.

## Accessibility & Inclusion

- Target WCAG 2.2 AA, in light mode and dark mode.
- Colour never carries a meaning alone. Verdict, trend and stock also show as words or icons.
