<?php

use App\Enums\ScraperStrategyType;

return [
    /*
    |--------------------------------------------------------------------------
    | Help link in sidebar.
    |--------------------------------------------------------------------------
    */
    'help_url' => env('HELP_URL', 'https://pricebuddy.jez.me?ref=pb-app'),

    /*
    |--------------------------------------------------------------------------
    | How many products to scrape at a time.
    |--------------------------------------------------------------------------
    */
    'chunk_size' => 10,

    /*
    |--------------------------------------------------------------------------
    | The url to the scraper service.
    |--------------------------------------------------------------------------
    */
    'scraper_api_url' => env('SCRAPER_BASE_URL', 'http://scraper:3000'),

    /*
    |--------------------------------------------------------------------------
    | Let the scrapers fetch private and reserved hosts.
    |--------------------------------------------------------------------------
    |
    | By default the scrapers refuse URLs whose host is internal, loopback,
    | link-local or otherwise reserved (SSRF protection). Set this to true only
    | if you track products on a host in your own network and trust every user.
    |
    */
    'allow_private_scrape_hosts' => (bool) env('SCRAPER_ALLOW_PRIVATE_HOSTS', false),

    /*
    |--------------------------------------------------------------------------
    | Trust a proxy to resolve the scrape target.
    |--------------------------------------------------------------------------
    |
    | For socks4 and socks5 proxies curl resolves the target locally, and the
    | request is pinned to the address that was checked. http(s), socks4a and
    | socks5h proxies resolve the target themselves, so PriceBuddy cannot see
    | which address they connect to. Set this to true only if the proxy enforces
    | the same target-address restrictions (no internal, loopback, link-local or
    | reserved addresses).
    |
    */
    'trust_proxy_target_resolution' => (bool) env('SCRAPER_TRUST_PROXY_TARGET_RESOLUTION', false),

    /*
    |--------------------------------------------------------------------------
    | Proxy endpoints allowed to resolve the scrape target.
    |--------------------------------------------------------------------------
    |
    | A store editor can set a store's proxy, so trusting a proxy to resolve the
    | target must not let them reach a private or loopback service. When the
    | trust above is enabled, only proxies whose host is public are trusted,
    | unless the host is listed here. Add hosts (comma separated) for a proxy on
    | your own network, for example a local solving proxy.
    |
    */
    'trusted_proxy_hosts' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SCRAPER_TRUSTED_PROXY_HOSTS', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Meta extraction (POST /api/meta-extraction).
    |--------------------------------------------------------------------------
    |
    | budget_seconds is the wall-clock ceiling for one request, covering the scrape,
    | any browser re-scrape and the AI healing agent. It is published to clients as
    | limits.meta_extraction_timeout_seconds in /api/client-config so they can set
    | their own abort from it rather than hardcoding a guess.
    |
    | heal_floor_seconds is the least remaining budget worth starting healing with.
    | Below it healing is skipped outright, since an agent run that gets cut off
    | costs the user the wait without any chance of a better answer.
    |
    */
    'meta_extraction' => [
        'budget_seconds' => (int) env('META_EXTRACTION_BUDGET_SECONDS', 25),
        'heal_floor_seconds' => (int) env('META_EXTRACTION_HEAL_FLOOR_SECONDS', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI provider circuit breaker.
    |--------------------------------------------------------------------------
    |
    | After this many consecutive failures a provider is treated as unavailable for
    | the cooldown, and callers working to a deadline skip it instead of paying the
    | timeout again. The cooldown doubles as the window: failures spread more thinly
    | than this never accumulate. Any success closes the breaker immediately.
    |
    */
    'ai_provider_breaker' => [
        'failure_threshold' => (int) env('AI_PROVIDER_FAILURE_THRESHOLD', 3),
        'cooldown_seconds' => (int) env('AI_PROVIDER_COOLDOWN_SECONDS', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Strategies to attempt for auto store creation.
    |
    | For each strategy, you can specify a selector and/or regex to attempt to
    | extract the data from the page. Selectors will be attempted first
    | with the first working match being used to create the store.
    |--------------------------------------------------------------------------
    */
    'auto_create_store_strategies' => [
        'title' => [
            ScraperStrategyType::SchemaOrg->value => [],
            ScraperStrategyType::Selector->value => [
                'meta[property="og:title"]|content',
                'title',
                'h1',
            ],
            ScraperStrategyType::xPath->value => [],
            ScraperStrategyType::Regex->value => [],
        ],
        'price' => [
            ScraperStrategyType::SchemaOrg->value => [],
            ScraperStrategyType::Selector->value => [
                'meta[property="product:price:amount"]|content',
                'meta[property="og:price:amount"]|content',
                '.a-price .a-offscreen',            // Amazon
                '[itemProp="price"]|content',
                '.price',
                '.product-price, .product-price-value',
                '[class^="price"]',
                '[class*="price"]',
            ],
            ScraperStrategyType::xPath->value => [],
            ScraperStrategyType::Regex->value => [
                '~\"price\"\:\s?\"(.*?)\"~',                       // Something that looks like a price, in a json object, eg "price": "99.99"
                '~\"price\"\:\s?(\d[\d,]*(?:\.\d{1,2})?)~',           // Unquoted price in a json object, eg "price": 99.99
                '~>\$([\d,]+(\.\d{2})?)<~',                         // Something that looks like a price, in a tag, eg >$99.99< or >$3,924.80<
                '~\$([\d,]+(\.\d{2})?)~',                           // Something that looks like a price, not in a tag
                '~₹\s*(\d[\d,]*(?:\.\d{2})?)~',                     // Indian Rupee: ₹99.00 or ₹1,999
                '~(?<![A-Za-z0-9])Rs\.?\s*(\d[\d,]*(?:\.\d{2})?)~',    // Indian Rupee: Rs.99.00 or Rs 1,999
                '~\bINR\s*(\d[\d,]*(?:\.\d{2})?)~',                  // Indian Rupee: INR 99.00
            ],
        ],
        'image' => [
            ScraperStrategyType::SchemaOrg->value => [],
            ScraperStrategyType::Selector->value => [
                'meta[property="og:image"]|content',
                'meta[property="og:image:secure_url"]|content',
            ],
            ScraperStrategyType::xPath->value => [],
            ScraperStrategyType::Regex->value => [
                '~\"(?:large|hiRes)\":\"(https?://[^\"]+)\"~', // Amazon, "hiRes" is null on small images
                '~\"image\"\:\s?\"(.*?\.jpg)\"~',   // Something that looks like an image, in a json object, eg "price": "99.99"
                '~\"image\"\:\s?\"(.*?\.png)\"~',   // Something that looks like an image, in a json object, eg "price": "99.99"
            ],
        ],
    ],
];
