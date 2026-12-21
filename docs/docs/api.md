# REST API

You can access PriceBuddy via its built-in REST API that can be used to create, read, update and delete
(CRUD) products, stores, tags and [product sources](/product-sources.html#via-api) programmatically. This is useful if any other external applications or 
extensions want to interact with PriceBuddy.

The [browser extension](/browser-extension.html) and the [CLI](/cli.html) are both built on this API,
so anything they do is available to your own scripts too.

## Authentication / API Tokens

To use any of the API endpoints, you must be authenticated. This is done via an API token. The token
belongs to the user who creates it. To create a token:

1. Log in to PriceBuddy.
2. Open the user menu (top right) and click **API keys**.
3. Click **Create API key** and type a **Name** for the key.
4. Under **Permissions**, select **All — full access**, or select **Custom — choose specific permissions**
   and select the permissions.
5. Click **Create**.

The next page shows the token one time only. Copy it and keep it in a safe place. The token gives the
same access as your password.

### Log in with a password

`POST /api/auth/login` with `{"email": "...", "password": "..."}` returns `201` and a new
all-access (`*`) token in `token`. Incorrect credentials return `401`.

`POST /api/auth/logout` with a token deletes **all** API tokens of that user, not only the token you
send. Clients that use other tokens, such as the browser extension, then stop working.

## API Documentation

The API documentation is generated using the application code and can be viewed via `/docs/api` url
(eg `https://my-pricebuddy.local/docs/api`).

Via the docs you can test out the API with your API token, see request and response formats and even
export the openapi json spec.

## Products

Products are managed via the standard CRUD endpoints (`GET/POST /api/products`,
`GET/PUT/DELETE /api/products/{id}`). The full request/response schema is in the
interactive docs at `/docs/api`. A few fields have behaviour worth calling out.

### Schedule & notification fields (writable via `PUT /api/products/{id}`)

| Field | Type | Notes |
| --- | --- | --- |
| `paused` | boolean | When `true`, the product is skipped by both the global schedule and any custom cadence. |
| `notify_in_stock` | boolean | Notify when a tracked URL becomes available again after being out of stock. |
| `notify_on_change` | boolean | Notify every time the price of a tracked URL goes up or down from its previous price. |
| `refresh_interval` | integer (seconds) or `null` | Custom check cadence. `null` follows the global fetch schedule. Setting or changing it makes the product due on the next run. |
| `ignore_price_below` | number, 0 or more, or `null` | [Price range validation](/features.html#price-range-validation): a check that finds a lower price saves no price and fails. In the default currency: when currency conversion is on, a price in another currency is converted first. The 12-month stats and the unusual-price check also use the range. |
| `ignore_price_above` | number, 0 or more, or `null` | A check that finds a higher price saves no price and fails. Must be more than `ignore_price_below`. An update that sends one limit is checked against the stored other limit. |
| `notes` | HTML string, up to 20,000 characters, or `null` | Rich-text notes about the product, as HTML. The product page removes unsafe HTML, such as scripts. A price check or an archive does not change them. An update without `notes` keeps them. |

`POST /api/products` also accepts `ignore_price_below`, `ignore_price_above` and `notes` when it
creates a new product. They apply to the checks after the first one. With `product_id`, the
request adds a listing to an existing product and does not change its range. Use `PUT` for that.

Allowed `refresh_interval` values (seconds): `300` (5m), `600` (10m), `900` (15m),
`1800` (30m), `3600` (1h), `7200` (2h), `14400` (4h), `21600` (6h), `43200` (12h),
`86400` (24h). Any other value is rejected with `422`.

Example — pause a product and set a 1-hour check interval:

```json
PUT /api/products/42
{
  "title": "Example product",
  "image": "https://example.com/image.jpg",
  "paused": false,
  "refresh_interval": 3600,
  "notify_in_stock": true
}
```

(`title` and `image` are required by the update endpoint.)

### Product tags

Use these endpoints to tag a product without resending `title` and `image`. Both
require the `product:update` ability.

| Endpoint | Result |
| --- | --- |
| `PUT /api/products/{id}/tags` | Replaces the product's tags with `{"tags": [<tag ids>]}`. Returns `200` and the new tag list. |
| `DELETE /api/products/{id}/tags/{tagId}` | Removes one tag from the product. Returns `204`. The tag record is not deleted. |

Send `{"tags": []}` to remove all tags. Each id must be one of your own tags, otherwise the
request returns `422`. Create tags first with `POST /api/tags`. To read a product's tags,
use `GET /api/products/{id}?include=tags`.

```json
PUT /api/products/42/tags
{
  "tags": [3, 7]
}
```

### Add URLs to a product (`POST /api/products/{id}/urls`)

Adds up to 50 URLs to a product in one request. The endpoint requires the
`product:update` ability. Each URL is scraped by a queued job, so the response is
`202` and does not wait for the scrapes.

| Field | Type | Notes |
| --- | --- | --- |
| `urls` | array of strings | Required. 1 to 50 URLs. |
| `price_factor` | number | Optional. Applied to every URL. Defaults to `1`. |
| `variant` | object | Optional. The [variant](/products.html#variants) every URL tracks, see [Tracking a variant](#tracking-a-variant). |
| `ignore_shipping` | boolean | Optional. Leave the store's shipping out of these URLs' prices ([ignore shipping](/products.html#ignore-shipping)). Defaults to `false`. |

The response lists the queued URLs and the skipped URLs. A skipped URL has a reason:
`invalid` (not an `http` or `https` URL), `duplicate` (it repeats an earlier URL in the
list) or `existing` (the product already has it for the same variant). A queued URL can
still fail, for example when the page has no price. The user then gets a "URL not added"
notification.

```json
POST /api/products/42/urls
{
  "urls": ["https://example.com/a", "https://example.com/b", "not a url"]
}
```

```json
{
  "data": {
    "queued": ["https://example.com/a", "https://example.com/b"],
    "skipped": [{ "url": "not a url", "reason": "invalid" }]
  },
  "message": "2 URLs queued"
}
```

### Edit or remove a link

`PUT /api/products/{id}/urls/{urlId}` edits one of the product's listings, and
`DELETE /api/products/{id}/urls/{urlId}` removes one. Both endpoints require
the `product:update` ability. For the edit, send `url`, `price_factor`, or
both; at least one of the two is required.

| Field | Type | Notes |
| --- | --- | --- |
| `url` | string | Optional. Re-points the listing at a new page. The new page's store and price are resolved before the update is saved. |
| `price_factor` | number | Optional. The multiplier the listing's prices are scaled by, eg `2` for a two-pack tracked as single units. Minimum `0.01`. |

Unlike `POST /api/products/{id}/urls`, which queues its scrapes, the update is
synchronous:

- A changed `url` scrapes the new page before the response is sent. The scrape
  can retry, and finding the store can send more requests, so the request can take
  more than 30 seconds. Set a long client timeout.
- If the new page cannot be resolved to a store or a price — or it no longer
  lists the [variant](/products.html#variants) the listing tracks — the response
  is `422` on `url` with `Unable to resolve a store or price for this URL`, and
  nothing is saved, even when `price_factor` was sent in the same request.
- A sent `price_factor` recalculates the listing's stored prices before the
  response is sent, so the returned prices are already up to date.

The response is `200` with the updated listing. A `404` means the product is not
yours, or the listing is not one of the product's.

Deleting a listing returns `204` with no body. **Deleting a listing also
deletes every price recorded for it** — the product's other listings and their
prices are untouched, and the product's price cache is refreshed before the
response is sent. The same `404`s apply as for the edit.

```json
PUT /api/products/42/urls/7
{
  "price_factor": 2
}
```

```json
{
  "data": {
    "id": 7,
    "url": "https://example.com/a",
    "product_id": 42,
    "store_id": 3,
    "price_factor": 2,
    "variant": null,
    "created_at": "2026-12-12T10:30:00.000000Z",
    "updated_at": "2026-12-12T10:31:12.000000Z"
  },
  "message": "Successfully Update Resource"
}
```

```json
DELETE /api/products/42/urls/7
```

```json
HTTP/1.1 204 No Content
```

### Tracking a variant

`POST /api/products` and `POST /api/products/{id}/urls` accept an optional `variant`
object. Stock and price for the URL then come from the matching
[variant](/products.html#variants), eg one size, rather than the whole page.

| Field | Type | Notes |
| --- | --- | --- |
| `variant.values` | array of strings | Up to 10 option values that must all match, eg `["Small", "Black"]`. |
| `variant.id` | string | Optional. Pins one exact variant by its ID, eg SKU. Used while the page still lists it. |

```json
POST /api/products/42/urls
{
  "urls": ["https://example.com/a", "https://example.org/b"],
  "variant": { "values": ["Small"] }
}
```

The same page can be added to a product once per variant. Each `price_cache` entry of a
product has a `variant` label, and URLs in `GET /api/stores/{id}?include=urls` return
their `variant`. Both are `null` for URLs that track the whole page. The store needs a
[variants strategy](/stores.html#variants-strategy) unless its pages list variants in
schema.org data. Without one the URL is not added.

### Insights (`GET /api/products/{id}?include=insights`)

The product detail endpoint can embed the full insights data set — price statistics,
deal score, percentile, price distribution, drop events, store showdown, seasonality,
availability, and target tracker — under a top-level `insights` key. It is **opt-in**:
pass `?include=insights`. Without it, the `insights` key is omitted. The data is served
from a cache that refreshes whenever prices update, so it is cheap to request.

The insights block is only available on the **detail** endpoint; the list endpoint
(`GET /api/products`) ignores `include=insights`.

`stats.lowest`, `stats.highest` and `stats.average` leave out the days outside the
product's price range (`ignore_price_below` and `ignore_price_above`). `dailyBest` keeps
every day. The range applies only when every listing of the product has a price factor
of 1. A change to the range rebuilds the cache.

Example response (truncated):

```json
{
  "data": {
    "id": 42,
    "title": "Example product",
    "insights": {
      "hasEnoughData": true,
      "bestPrice": 95.0,
      "bestStore": "Acme",
      "dealScore": { "score": 8.5, "verdictKey": "great", "verdict": "Great time to buy", "isAllTimeLow": false, "lowConfidence": false },
      "stats": { "lowest": 80.0, "highest": 120.0, "average": 100.0, "current": 95.0, "percentVsAverage": -5.0 },
      "percentile": { "beatFraction": 0.75, "percentCheaperThan": 75 },
      "targetTracker": { "target": 90.0, "current": 95.0, "gap": 5.0, "progressPercent": 40 }
    }
  }
}
```

### Finding a product by page URL

`GET /api/products?filter[url]=<raw page URL>`

Returns every product tracking that page. Matching is normalised, so all of these find
the same product:

```text
https://www.target.com.au/p/xbox-controller/
http://target.com.au/p/Xbox-Controller
https://target.com.au/p/xbox-controller?utm_source=news&gclid=abc
```

Scheme, port, userinfo, fragment, a leading `www.`, trailing slashes and letter case are
all ignored, as are tracking parameters (`utm_*`, `gclid`, `fbclid`, `ref`, `tag` and
others — see `config/url_matching.php`). Parameters that identify a product, such as
Shopify's `?variant=`, are significant and are NOT ignored, so two variants of the same
page remain distinct products.

An unmatched or unparseable URL returns `200` with an empty `data` array, never an error.

### Searching products by title

`GET /api/products?filter[search]=<terms>`

Returns your products whose title contains every term, in any order. Terms are separated
by whitespace. Matching is case-insensitive and partial, so `sony headphones` finds
"Sony WH-1000XM5 Wireless Headphones". The characters `%` and `_` match only themselves.
An empty or whitespace-only value returns every product. More than 10 terms returns `422`.

The filter works with `fields[products]`, `sort` and `per_page`, for example:

```text
GET /api/products?filter[search]=sony&fields[products]=id,title,image&sort=-updated_at&per_page=50
```

### Filtering by products list tab

`GET /api/products?filter[segment]=<segment>`

Returns your products in one tab of the products list. The tabs and the API use the same
rules and the same cached results.

| Segment | Products |
| --- | --- |
| `all` | Every product. |
| `good` | Good to buy: a good or great verdict with enough price history, and a store has it in stock. |
| `lowest` | At the lowest price on record. |
| `pricey` | A pricey or "wait" verdict. |
| `alerts` | A target price, a target percent, a stock alert or a price change alert. |
| `attention` | Not paused, and a listing failed its last check or has no price yet. |
| `paused` | Paused. |

Another value returns `422`. A segment can be combined with the other filters, for example
`filter[segment]=good&filter[search]=sony`.

The results are cached for each user for up to 5 minutes. A change to one of your products
clears the cache. A rule that depends on the time, such as the age of a price, can lag by up
to 5 minutes.

### Marking the listing you are on

`GET /api/products/{id}?include=insights&current_url=<raw page URL>`

When `current_url` is supplied, every entry in `price_cache` gains an `is_current`
boolean, true for the listing matching that page. The same URL normalisation applies.
Without the parameter the key is absent and the response is unchanged.

All matching entries are flagged, so a product tracking the same page twice gets `true`
on both. `current_url` is also accepted on `GET /api/products`.

### Check results

Each `price_cache` entry has the result of the listing's last check:

| Key | Type | Notes |
| --- | --- | --- |
| `last_checked` | string or `null` | Date and time of the last check. |
| `check_failed` | boolean | `true` when the last check failed. The entry keeps the last good price. |
| `check_reason` | string or `null` | Why the check failed, when PriceBuddy knows: `price_below_range` or `price_above_range`. |

A listing that never had a good check has no `price_cache` entry. An entry written before
1.1.0 lacks these keys until the price cache is rebuilt, for example by the next check.

### Converted prices

When [currency conversion](/settings.html#currency-conversion) is on, a `price_cache` entry
from a store in another currency is converted: `price`, `unit_price` and `history` are in
the default currency, and `currency` and `locale` are the default ones. The entry also has
the store's own values:

```json
{
  "price": 2069.3,
  "unit_price": 2069.3,
  "currency": "CAD",
  "original_price": 1453.63,
  "original_unit_price": 1453.63,
  "original_currency": "USD",
  "original_locale": "en_US",
  "exchange_rate": 1.4235
}
```

`exchange_rate` is the rate of the latest price: 1 unit of `original_currency` in
`currency`. Entries that were not converted have no `original_*` keys.

## Client config

`GET /api/client-config`

Capability discovery, so a client can tell whether this instance supports the URL
matching endpoints without probing for a 4xx.

```json
{
  "data": {
    "capabilities": {
      "products_filter_url": true,
      "products_filter_search": true,
      "products_current_url": true,
      "products_sparse_fieldsets": true,
      "products_tags": true,
      "products_urls_manage": true,
      "stores_filter_domain": true
    },
    "limits": {
      "meta_extraction_timeout_seconds": 25
    },
    "app_version": "1.4.2"
  }
}
```

`limits` publishes this instance's own ceilings so a client can configure itself from them
rather than hardcoding a guess that silently drifts.

Requires a token with the `client-config:read` ability, or an all-access token. Tokens
created before this endpoint existed will need re-minting to gain the ability.

The response carries an `ETag` and `Cache-Control: private, max-age=86400`. Send
`If-None-Match` to get a `304`.

## Stores

Stores are shared by all users, so `GET /api/stores` and `GET /api/stores/{id}` return
every store, whoever created it. A store's `user_id` records who created it. The server
sets it, and an edit does not change it.

- Any user can create a store and edit any store.
- Only an admin can delete a store, because a delete removes every user's URLs and prices
  for that store. A non-admin gets `403`.
- `include=urls` and `include=products` only return your own URLs and products.
  `include=user` returns the creator only to the creator. Everyone else gets `null`.

### Finding a store by domain

`GET /api/stores?filter[domain]=<bare host>`

Exact match on a host such as `www.Target.com.au` or `location.host` with a port. A
leading `www.`, letter case and any port are ignored. Unlike `filter[domains]`, which is
a partial match, this will not match a substring.

Advertised as the `stores_filter_domain` capability in `/api/client-config`.

### Scrape strategy values

Each `scrape_strategy` slot (`title`, `price`, `image`) has a `type` and, for most types, a
`value` holding the extraction expression. `schema_org` reads the page's embedded metadata
and takes no expression:

| `type` | `value` |
| --- | --- |
| `schema_org` | Must be omitted or `null`. Sending one is a 422. |
| `selector`, `xpath`, `regex`, `json` | Required, and must be a non-empty string. |

`POST /api/stores`, `PUT /api/stores/{id}` and `POST /api/meta-extraction` all enforce this
identically, so any strategy that meta-extraction accepts can be saved as-is.

A stored `schema_org` strategy round-trips without a `value` key at all — the API returns
`{"type": "schema_org"}`, which is valid input to all three endpoints.

The optional `variants` slot says where the store lists product variants. Its `type` is
one of `schema_org`, `selector`, `regex`, `json` or `dom`, and `value` is required for
`selector`, `regex` and `dom`. The other fields are `path`, `options` (array),
`availability`, `out_of_stock`, `price`, `id` and `price_divisor`. See
[Variants strategy](/stores.html#variants-strategy).

```json
"variants": {
  "type": "selector",
  "value": "script#__NEXT_DATA__",
  "path": "props.pageProps.product.variants",
  "options": ["options.*.value.*.label"],
  "availability": "inventory.isInStock",
  "price": "prices.price",
  "id": "sku"
}
```

### Price adjustments

A store's [price adjustments](/stores.html#price-adjustments) are in
`settings.price_adjustments`, and its shipping strategy is the optional `shipping` slot of
`scrape_strategy`:

| Field | Rules |
| --- | --- |
| `settings.price_adjustments.tax_included_percent` | Number from 0 to 100 |
| `settings.price_adjustments.tax_percent` | Number from 0 to 100 |
| `settings.price_adjustments.shipping_cost` | Number, 0 or more, in the store's currency |
| `settings.price_adjustments.free_shipping_from` | Number, 0 or more (0 is no threshold) |
| `settings.price_adjustments.tax_on_shipping` | Boolean |
| `scrape_strategy.shipping.type` | `selector`, `xpath`, `regex` or `json` (not `schema_org`) |

`POST /api/stores` and `PUT /api/stores/{id}` accept them from an admin. For other users, the saved values are kept. A change made through the API
applies to new prices only: saved prices are not recalculated. While the store's saved prices
are being recalculated (started from the store page), a `PUT` that changes the price
adjustments or the shipping strategy returns `409` with `{"message": "Prices for this store are being recalculated. Try again shortly."}`. Other
changes are saved as usual.

Each price is the price you pay. In a product's `price_cache`, an entry from a store with
adjustments has a `price_breakdown` of `{"page": …, "tax": …, "shipping": …, "shipping_not_counted": …}`:
the parts that add up to its price, and whether the listing ignores shipping the store would
charge. It is `null` when the price is the page price.

### Currency & locale

Every store in `GET /api/stores` and `GET /api/stores/{id}` carries a `currency` (ISO 4217, e.g.
`"AUD"`) and a `locale` (BCP-47, e.g. `"en-AU"`). These are resolved values: a store's own
`settings.locale_settings` if set, otherwise the app-level defaults from Settings. Reading the raw
`settings` blob is not equivalent — most stores have no `locale_settings` key at all.

Both are computed, not columns, so they cannot be named in `fields[stores]`. They are still
returned correctly when other sparse fieldsets are used.

## Meta Extraction

`POST /api/meta-extraction`

Use this endpoint to extract `title`, `price`, and `image` from a product URL without persisting anything.
It automatically uses a matching store configuration based on the URL domain and can also accept a
`store` override payload when you want to test a custom scrape strategy.

Example request:

```json
{
  "url": "https://example.com/product",
  "store": {
    "settings": {
      "scraper_service": "http",
      "cookies": "sessionid=abc123"
    },
    "scrape_strategy": {
      "title": { "type": "selector", "value": "meta[property=\"og:title\"]|content" },
      "price": { "type": "selector", "value": "meta[property=\"og:price:amount\"]|content" },
      "image": { "type": "selector", "value": "meta[property=\"og:image\"]|content" }
    }
  }
}
```

`scraper_service` takes `http`, `api` or the key of a [scraper provider](/stores.html#scraper-providers) your admin added.

The response shape is:

```json
{
  "data": {
    "title": "Example product",
    "price": 35.0,
    "currency": "AUD",
    "locale": "en-AU",
    "image": "https://example.com/image.jpg",
    "healing": { "attempted": false, "applied": false, "reason": "disabled" }
  }
}
```

The `price` field is normalized to a numeric value in both the store-backed and auto-create paths.

`currency` (ISO 4217) and `locale` (BCP-47) tell a client how to format `price`. They come from
the matched store's locale settings, falling back to the app-level defaults when no store could be
resolved (in which case `store` is `{}`). Both are always present. The embedded `store` object
carries the same two fields.

### AI healing and the request budget

When the deterministic scrape finds no price, this endpoint can ask the AI healing agent to work
out a strategy. That is slow, so it is **opt-in**: send `"heal": true`. The default is `false`,
which returns the deterministic result immediately.

Prefer the default when testing selectors a user just entered — healing may propose a *different*
strategy than the one under test. Use `heal: true` for an explicit "work it out for me" action,
and tell the user it will take longer.

The whole request is bounded by `price_buddy.meta_extraction.budget_seconds` (default 25,
`META_EXTRACTION_BUDGET_SECONDS`), covering the scrape, any browser re-scrape, and the AI call —
which is given the time remaining rather than the provider's own timeout. When less than
`heal_floor_seconds` (default 5) remains, healing is skipped rather than started and cut off.
The scrape can use the whole budget. With `heal: true`, the scrape leaves `heal_floor_seconds`
for the AI call.
Read the ceiling from `limits.meta_extraction_timeout_seconds` in `/api/client-config` instead of
hardcoding a client-side abort.

Healing never fails the request. Whatever happens, the response is a 200 carrying the
deterministic result, and `healing` says what became of it:

```json
"healing": { "attempted": true, "applied": false, "reason": "timeout" }
```

| `reason` | meaning |
| --- | --- |
| `null` | healing ran and its config was applied (`applied: true`) |
| `disabled` | not requested, the store opted out, or no healing provider is configured |
| `not_needed` | the deterministic scrape already produced a usable result |
| `timeout` | the budget ran out, or too little remained to start |
| `error` | healing ran but errored or produced no usable config |
| `provider_unavailable` | the AI provider's circuit breaker is open — see below |

A provider that fails repeatedly stops being tried. After
`price_buddy.ai_provider_breaker.failure_threshold` consecutive failures (default 3,
`AI_PROVIDER_FAILURE_THRESHOLD`) it is treated as unavailable for
`cooldown_seconds` (default 300, `AI_PROVIDER_COOLDOWN_SECONDS`), and this endpoint
skips it with `reason: "provider_unavailable"` instead of spending the budget to
rediscover the same failure. Any successful generation closes it immediately.

Unlike the other reasons this is about the instance, not the page: the same URL is worth
retrying once the provider recovers. Only callers on a deadline consult the breaker — the
admin UI's heal button and queued healing keep exercising the provider, so a recovery is
picked up promptly.
