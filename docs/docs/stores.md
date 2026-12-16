# Stores

A store tells PriceBuddy how to scrape the price (and other information) 
from a website. A number of stores are pre-configured, but you can also
add your own.

Stores are shared between all users in PriceBuddy, so if you add a store
it will be available to all users. Any user can edit a store. Only an admin
can delete a store, because deleting it also deletes every user's URLs and
prices for that store.

The store page groups its settings in tabs:

* **Store** - The name, domains, locale and currency, and notes.
* **Product data** - Where to find the title, price and image on a product page.
* **Stock & variants** - The [availability strategy](#availability-strategy), the
  option to treat a missing price as out of stock, the text that maps to each stock
  status, and the [variants strategy](#variants-strategy).
* **Price adjustments** - [Tax and shipping](#price-adjustments), including the
  [shipping strategy](#shipping-strategy).
* **Advanced** - The [scraper service](#scraper-service), cookies and AI options.

Below will go into more detail on how to add or configure your own stores.

## Flipkart and Amazon India

The India preset adds Flipkart and Amazon India, with prices in Indian rupees
(`INR`). Flipkart loads product details with JavaScript, so it uses the browser
based API scraper. Keep the `scraper` service running for Flipkart. Amazon India
uses the HTTP scraper. To add the preset on an existing installation, run:

```bash
docker compose exec app php artisan buddy:create-stores india
```

## Takealot (South Africa)

Takealot loads product details with JavaScript, so it requires the browser based
API scraper. HTTP auto store creation cannot detect its price from the initial
page HTML.

On an existing installation, add the South Africa preset with:

```bash
docker compose exec app php artisan buddy:create-stores south-africa
```

If Takealot already exists, use the same command with `--update` to replace its
configuration with the preset. This overwrites any custom settings for that store.
The preset uses `en_ZA`, prices in South African rand (`ZAR`), and a five second
wait for product details to load. Keep the `scraper` service running and use
**Stores → Takealot → Test** to check a product URL before adding it.

New installations using `DEFAULT_STORES_COUNTRY=all` include this preset. To seed
only South African stores, set `DEFAULT_STORES_COUNTRY=south-africa`.

## GeeWiz (South Africa)

GeeWiz sits behind Cloudflare, which rejects plain HTTP requests, so it requires
the browser based API scraper. The preset reads the product's Schema.org data
(title, price, image and availability) and uses `en_ZA` with South African rand
(`ZAR`). Keep the `scraper` service running and use **Stores → GeeWiz → Test**
to check a product URL before adding it.

Add the preset to an existing installation with the same South Africa command:

```bash
docker compose exec app php artisan buddy:create-stores south-africa
```

If a GeeWiz store was previously auto-created from a product URL, it keeps
matching `geewiz.co.za` first (the oldest matching store wins), so the new preset
will not be used for products already linked to it. The `--update` option only
updates a store whose slug is `geewiz`. An auto-created store has a different slug,
so the command creates a second store and leaves the old one unchanged. Instead,
copy the preset's strategy and scraper settings onto the existing store. Do not
delete a store that has tracked URLs.

## Store name

As you would expect, this is just used for store identification in the UI.

## Domains

This is a list of domains that the store is valid for. When you add a product
URL, the domain is extracted then PriceBuddy will do a lookup for any stores
with a matching domain name. Once a match is found the settings are used to
scrape content from that stores product page.

You can add more than one domain to a store, for example, `amazon.com` and 
`www.amazon.com`.

## Strategies

These are the rules that PriceBuddy uses to extract the price, title, image
and optionally availability from the product page. There is multiple ways to
extract these details and you can mix and match different strategies.

### Schema.org (JSON-LD)

Probably the most robust way to extract data from a product page, this method 
reads the JSON-LD data to extract the product detail.

You can read about the spec [here](https://schema.org/Product). It will only
work if the retailer has added the JSON-LD data to the page, but if it does
exist, this is the recommended method.

When a store is auto-created, it will test this strategy first.

### CSS Selector

This is the most common strategy and is used to extract data. There are plenty
of tools and resources to help with this, but the most common way is to use
the browser developer tools to inspect the page and find the element you want.

Right click on the data you want to extract and select `Inspect` from the menu,
The developer tools will open and highlight the element in the DOM. Right click
on the element and select `Copy` then `Copy selector`. You can then paste this
into PriceBuddy.

#### Example for getting the price using CSS Selector

On `amazon.com` we use developer tools to get the selector `span.a-price`

![CSS Selector](/css-selector.png)

Then in PriceBuddy, we add the selector `span.a-price` to the price field.

![CSS Selector Price](/css-selector-price.png)

#### More about CSS Selectors

There is plenty of ways to select elements in CSS, you can use classes (eg `.price`), 
ids (eg `#price`) or even attributes (eg `[data-name="price"]`). Some Googling will
teach you more here, for example [this resource](https://www.geeksforgeeks.org/css-selectors/).

#### Getting the value of an attribute

If the data you want to extract is part of an attribute, you can use the `|` symbol
to get the value. For example, if the html looked like this:

```html
<div class="product" data-price="10.00">
```

You would use the selector `.product|price` to get the value `10.00`.

#### The most common CSS Selectors for extracting data

* Title - `meta[property=og:title]|content`
* Price - `meta[property=og:price:amount]|content`
* Image - `meta[property=og:image]|content`

But every site is different.

## Availability strategy

Availability is optional, but recommended for stores where products can be
pre-order, back order, sold out, or discontinued.

To configure it:

* Add an availability strategy to scrape the availability text from the page
* Under **Stock status text**, add match values to map that scraped text to a status
* Choose a default status when no match is found

This lets PriceBuddy show stock information in the product view and avoid
treating unavailable items as normal price matches.

When the availability strategy type is **Schema.org**, PriceBuddy infers the
status directly from the page's schema.org availability value, so you don't need
to configure match values for it.

### Missing price means out of stock

Some stores, such as Amazon, remove the price from the page when a product is out
of stock. Normally a missing price is a scrape error, so the product cannot be added.
If AI self-healing is enabled, it can also change the price selector to a different
price on the page, such as the price of a related product.

To prevent this, enable **Treat a missing price as out of stock** on the store's
**Stock & variants** tab. A page that has a title but no price is then marked as
out of stock. You can still add the product, and AI self-healing does not run.

A page without a title is still an error. A broken price selector on this store also
looks like out of stock, so check the store with **Test** (see [Testing a store](#testing-a-store)) if many of its products
show as out of stock.

### Regex

Regular expressions are a powerful way to extract data from a page. It is more 
complex to use than CSS selectors but can be more flexible. 

#### Example for getting the price using Regex

If the html contained something like this:

```html
{"price": "10.00", "currency": "USD"}
```

We could use the regex `~\"price\": \"(.*?)\"~` to extract the price. 

#### Tools for testing Regex

One of the best tools for testing regex is [regex101](https://regex101.com/). Paste the 
"source" of your page into the "Test String" box and your regex into the
"Regular Expression" box. You can then see what matches your regex will find.

### JSON Path

JSON Path is a way to extract data from a JSON object. This is useful when the
data source is an API that returns JSON. The format used is more "dot notation" 
than JSON path, but it is similar.

#### Example for getting the price using JSON Path

If your JSON looks like this:
```json
{
  "product": {
    "title": "Product Name",  
    "price": 10.00
  }
}
```

You would use the JSON Path `product.price` to extract the price.

## Variants strategy

The variants strategy is optional. It tells PriceBuddy where the store lists a
product's variants (sizes, colours, screen sizes, ...) and the stock and price of
each. It is only used by product URLs that track a
[variant](/products.html#variants).

Use **Test** (see [Testing a store](#testing-a-store)) to check it: the results list
every variant found, with its stock, price and ID.

Stores list variants in one of three ways. View the page source to see which one a
store uses.

### Schema.org (automatic)

When no type is set, PriceBuddy reads variants from the page's schema.org data. Two
forms are supported:

* A `ProductGroup` with a `hasVariant` list. Option values come from `size`, `color`,
  `material`, `pattern`, the properties in `variesBy`, and `additionalProperty`.
* A `Product` with a list of `offers`, each with a `name` or `itemOffered`. A single
  offer only counts when its `itemOffered` has a variant property such as `size` or
  `color`, because a lone offer is usually for the whole product.

Many stores only publish one offer for the whole product. Those need one of the
other types.

### JSON in the page

Many stores put their product data in the page as JSON. Choose **JSON in the page
(CSS selector)** or **JSON in the page (Regex)** to find it, or **JSON response** when
the whole response is JSON. Then use dot paths, like [JSON Path](#json-path), to read it:

* **Variants path** - the list of variants in the JSON. Leave empty if the JSON is the
  list.
* **Option paths** - one or more paths inside each variant to its option values. Use
  `*` to read every item in a list.
* **Availability path** - the variant's stock. This can be `true`/`false`, a count, a
  schema.org availability, or text such as "Sold out". Other text is matched with the
  store's [availability strategy](#availability-strategy) match values.
* **Price** - optional, for stores where variants have different prices.
* **Price divisor** - optional, eg `100` when prices are in cents.
* **ID** - optional, a unique value per variant such as its SKU. It is used when a
  variant is picked with **Detect variants**.

#### Example: Next.js stores

Stores built with Next.js have a `<script id="__NEXT_DATA__">` tag. For example
sportsshoes.com lists each size like this:

```json
{"props": {"pageProps": {"product": {"variants": [
  {"sku": "TNF1639_Small_1278467",
   "prices": {"price": 38.99},
   "inventory": {"isInStock": false},
   "options": [{"value": [{"label": "Small"}], "group": "Generic Size"}]}
]}}}}
```

* Type - JSON in the page (CSS selector)
* JSON selector - `script#__NEXT_DATA__`
* Variants path - `props.pageProps.product.variants`
* Option paths - `options.*.value.*.label`
* Availability path - `inventory.isInStock`
* Price - `prices.price`
* ID - `sku`

#### Example: WooCommerce

WooCommerce puts the variants in an attribute of the add to cart form:

* Type - JSON in the page (CSS selector)
* JSON selector - `form.variations_form|data-product_variations`
* Option paths - `attributes.*`
* Availability path - `is_in_stock`
* Price - `display_price`
* ID - `sku`

#### Example: Shopify

Many Shopify themes include the product as JSON, for example in
`<script type="application/json" data-product-json>`. The exact tag depends on the
theme. Prices are in cents.

* Type - JSON in the page (CSS selector)
* JSON selector - `script[data-product-json]`
* Variants path - `variants`
* Option paths - `options.*` (or `option1`, `option2`, `option3`)
* Availability path - `available`
* Price - `price`
* Price divisor - `100`
* ID - `id`

#### Using a regex

With **JSON in the page (Regex)**, put the JSON in a capture group, for example
`var product = (\{.*?\});`. As with other regex strategies, a pattern that starts with
`<` and ends with `>` is read as already delimited, so leave out the opening `<` of a
tag, eg `id="product-json">(.*?)</script>`.

### Page elements

Some stores only show variants as elements on the page, such as size buttons that
are disabled or crossed out when sold out. Choose **Page elements**:

* **Variant element selector** - a CSS selector for one element per variant, eg
  `.size-selector button`.
* **Label selector** - optional, a selector or `|attribute` inside the element for its
  label, eg `|data-size`. Leave empty to use the element's text.
* **Out of stock when** - a selector the element (or a child) matches when sold out,
  eg `[disabled], .is-sold-out`, or an `|attribute` it has, eg `|aria-disabled`. An
  attribute set to `false` does not count.
* **Price** and **ID** - optional selectors or `|attribute`s inside the element.

If the store draws these elements with JavaScript, use the
[browser based scraper service](#browser-based-request-api).

Stores that only show a variant's stock after you click it, or load it with a
separate request, are not supported.

## Locale

This is default locale settings for the store, the default can be set in 
[Settings](/settings.html) but this will override that for this store.

**Locale** - This should match the locale/language of the store.
Eg. `en_US` for English (United States) or `fr_FR` for French.
**Currency** - This should match the currency of the store.
Eg. `USD` for US Dollars or `EUR` for Euros.

NOTE: Mixing currencies on the same product results in incorrect price 
comparisons and aggregates.
The min/average/max price summary is hidden when linked stores use different currencies.

To change the locale and currency of many stores at once, select them in the
store list and use the bulk action **Set locale and currency**. The store list
shows the currency of each store.

Saved prices do not store a currency. PriceBuddy shows them in the store's current
currency. If you change the currency, saved prices keep their numbers and are not
converted. Use this to correct a store that has the wrong currency. Do not use it
when a store changes the currency it sells in, because old and new prices then mix.

After you change the locale or currency, a queued job updates the products that use the
store, in batches of 50. Until the queue worker runs it, a product page can still show
the old currency.

## Price adjustments

The price on a store's page is not always the price you pay. A store in another
country may show its own country's tax and add yours at checkout, and many stores
add shipping. Price adjustments make PriceBuddy save the price you pay instead, so
target prices, alerts, history and insights all compare what you would really pay.

Stores are shared, so a store's price adjustments change every user's prices from
that store. Only an admin can change the price adjustments, the shipping strategy,
and recalculate prices. For other users, the fields are read only, and the API
keeps the saved values when they send new ones. Each user can still
[ignore shipping](/products.html#ignore-shipping) on their own URLs.

* **Page price includes tax (%)** - The tax already in the price on the page.
* **Tax you pay (%)** - The tax you pay at checkout.
* **Flat shipping fee** - Added to every price, in the store's currency. It is used
  when the store has no [shipping strategy](#shipping-strategy), or when that strategy
  finds nothing on the page.
* **Free shipping from** - The flat shipping fee is free when the price after tax
  reaches this amount, for stores with "free shipping from €50" offers. An item at
  exactly the amount ships free. Leave it at 0 for no threshold. Shipping read from
  the page is used as it is, since the page already says when an item ships free.
* **Apply tax to shipping** - Off: shipping is added as entered. On: shipping gets the
  same tax adjustment as the page price, such as import VAT charged on the goods and
  the delivery.

The two tax fields swap one tax for the other. Examples:

* A German store showing 19% VAT, delivering to Portugal where you pay 23%: `19` and
  `23`. A page price of €324.80 becomes €335.72.
* A store showing prices without tax, where you pay 23%: `0` and `23`.
* Removing a 23% tax, for example when buying as a business: `23` and `0`.

Leave everything at 0 when the page shows the price you pay. Stores are shared, so
the adjustments apply to every user's prices from the store.

Each product's listings can still [ignore shipping](/products.html#ignore-shipping), for
the stores where you usually combine orders.

PriceBuddy keeps the page price next to the price you pay. Wherever a price is not the
page price, it is marked with `*`, and hovering over or tapping the `*` shows what it is
made of, such as `€324.80 + €10.92 tax + €7.65 shipping`. Price alerts include the same
breakdown on a line of their own.

### Applying changes to past prices

When you change a store's price adjustments, choose which prices the new settings
apply to before saving:

* **All past prices** - Every saved price from the store is recalculated from its page
  price. Use this when you first set up a store.
* **Prices since a date** - Only prices saved on or after that day are recalculated.
  Use this when a tax rate changed on a known date.
* **New prices only** - Saved prices stay as they are.

The recalculation runs in the background, in batches, so the queue worker must be
running. It uses the settings you saved, sends no alerts, and leaves alone prices saved
after it started, which already use those settings. Then it rebuilds the cached prices
and insights of the products involved. If it stops with an error (it is logged), each
product's cached prices catch up at its next scheduled price check.

After saving, a notice says roughly how long it takes, if nothing else is queued ahead of
it. A product checked every hour for a year has about 8,760 prices. Measured on a machine
limited to 2 CPU cores, with MySQL 5.7 and the database queue (slower hardware takes
longer):

| Products | Saved prices | Time |
| --- | --- | --- |
| 1 | 2,000 | 0.8 s |
| 1 | 6,200 | 1.3 s |
| 1 | 10,000 | 1.9 s |
| 10 | 87,600 | 14 s |

While a recalculation is under way, the store's price adjustments and shipping strategy
cannot be changed. Saving them shows how long it has been running and keeps what you
typed, so you can save again a moment later. Other store settings save as usual. After
10 minutes with no progress, the notice asks whether the queue worker is running, and
after 30 minutes the recalculation is taken as abandoned: saving goes ahead, and a new
one can start.

To recalculate later, use **Recalculate prices** at the end of the **Price adjustments**
tab of the store page. It works
out saved prices again with the saved settings, for all past prices or since a date.
Use it if a recalculation stopped with an error, or after changing settings with "New
prices only". It cannot start while another one is under way.

Changing a store's price adjustments through the API applies them to new prices only.
While a recalculation is under way, the change is refused with `409 Conflict`.

### Shipping strategy

A shipping strategy reads the shipping cost from the product page, for stores where it
depends on the item. It works like the other strategies, except that it cannot use
Schema.org. A value with a number in it is the shipping cost, a value without one, such
as `FREE`, is free shipping, and when the strategy finds nothing the flat shipping fee is
used and a warning is logged. Point the strategy at the shipping cost only: a text such
as "Free delivery over €35" would read as €35.

On Amazon, which shows the delivery cost to your location, this reads it:

```
#mir-layout-DELIVERY_BLOCK [data-csa-c-delivery-price]|data-csa-c-delivery-price
```

Use [Test](#testing-a-store) to see what the strategy finds. When past prices are
recalculated, the shipping read from their pages is counted while the store has a
shipping strategy. Without one, the flat fee is used, but the amounts are kept, since a
past page cannot be read again: adding the strategy back counts them again.

## Cookies

Some stores only show the correct product page or price when a cookie is sent
with the request.

You can add cookies to a store so PriceBuddy includes them whenever it scrapes
that site. This can help with stores that require a location, age check, login,
or other session-based preference before they reveal the real product data.

## Scraper service

This is what PriceBuddy uses get the HTML of the product page. There are two
built in services available. An admin can add more with
[scraper providers](#scraper-providers):

### Curl based HTTP request (HTTP)

This is the default and preferred method. It gets the HTML of the page using a basic
HTTP request, this is the same as what you would get if you "view source" on a
webpage. 

It is the fastest and most reliable method, however many modern websites require 
JavaScript to render the page. This method will not work on those sites.

### Browser based request (API)

This method uses a headless browser to render the page and get the HTML. This is
means that JavaScript is executed and the page is rendered as if you were viewing
it in a browser.

We use [SeleniumBase Scrapper](https://github.com/jez500/seleniumbase-scrapper) to do this, which is a 
docker image running a headless browser. Internally it uses [SeleniumBase](https://seleniumbase.io/).

There are many advanced settings you can use with this service if the site you are
scraping is proving difficult to get the data from. 

The [SeleniumBase Scrapper docker image](https://hub.docker.com/repository/docker/jez500/seleniumbase-scrapper)
is interchangeable with [Scrapper](https://github.com/amerkurev/scrapper) and was based on the scrapper api.

If you are using Scrapper, it provides its own web interface for testing and debugging, if you're using
the default `docker-compose.yml` you can access this at `http://localhost:3000`. 

## Scraper providers

A scraper provider is a service that gets the product page for PriceBuddy, or
gets the product data without a page. Use one for a site that blocks the
[HTTP and browser services](#scraper-service). Providers are off until an admin
turns them on.

### Add a provider

1. Go to **Settings > Scraping > Scraper providers**. Only an admin can see it.
2. Click **Add provider** and pick a service from the catalogue.
3. Give the provider a name and fill in its fields. A provider stays off until
   its required fields are filled.
4. Click **Add provider**. The provider now shows in the **Scraper service** list
   of every store, under the name you gave it.

You can add the same kind of service more than once, for example two custom
fetch APIs with different endpoints. Each one has its own name, settings and
switch. See [Settings](/settings.html#scraper-providers) for the provider list,
editing, the switch and deleting.

PriceBuddy encrypts keys and passwords before it saves them. When you open the
settings again the field is empty. Leave it empty to keep the stored key, or type
a new value to replace it.

### Kinds of provider

| Service | Kind | What it needs |
|---|---|---|
| ScrapingBee | Fetch API | API key |
| ZenRows | Fetch API | API key |
| ScraperAPI | Fetch API | API key |
| Scrapfly | Fetch API | API key |
| Firecrawl | Fetch API | API key |
| Scavio | Product API | API key |
| Asin | Product API, through a watchlist | API key |
| Custom fetch API | Fetch API | Endpoint, and a key unless authentication is **None** |
| Custom proxy | HTTP proxy | Host and port |

A **fetch API** takes the product URL and returns the page HTML. PriceBuddy then
reads the HTML with your store strategies, as it does for the other services.
ZenRows and ScraperAPI give the status of the product page in the status of
their own response. PriceBuddy has not confirmed that those vendors pass a
blocked or missing page through as a 403 or 404. If a blocked page looks like a
good scrape, check the vendor docs.

**Scavio** is a **product API**. It takes a product ID from the URL and returns
the product data as JSON. It reads Amazon products on the Amazon marketplaces it
serves, and products on walmart.com. A URL on any other site is not supported.
See [Product API stores](#product-api-stores).

**Asin** is a **product API** for Amazon that works through the watchlist of
your Asin account. It reads Amazon products on amazon.com, .co.uk, .de, .fr,
.it, .es, .ca, .co.jp, .com.br, .com.mx and .in. See [Asin](#asin).

#### Asin

[Asin](https://www.asin.dev) keeps a watchlist of Amazon products and checks
each one on its own schedule. PriceBuddy uses that watchlist:

- The first scrape of a product adds it to the watchlist and waits for Asin's
  first check, up to 45 seconds. The default timeout is 60 seconds.
- Asin then checks the product once a day, for 1 credit per check. Later scrapes
  read the latest check and cost no credit, however often PriceBuddy scrapes.
  A price can be up to a day old.
- Asin sends drop alert emails by default, and each one costs credits.
  PriceBuddy turns the alert off on every product it adds. A product you already
  track in Asin keeps its own settings.
- When a check did not go through, PriceBuddy shows why and saves no price: the
  product is paused in Asin, the account has no credits or an unconfirmed email,
  Amazon has no product for the ASIN, or the first check is still running.

To stop the checks of a product, remove it from your Asin watchlist as well.

#### Custom fetch API

Use this for a service that has no preset, for example a self-hosted
FlareSolverr. Its settings are:

| Setting | What it does |
|---|---|
| Endpoint | The API URL. |
| Method | `GET` or `POST`. |
| Request format | Send the params in the query string, or as a JSON body. |
| URL param | The param that holds the product URL. Default `url`. |
| Authentication | `None`, `Key in a query param`, `Bearer token`, `Basic auth, user and password`, or `Basic auth, key as user` (the key is the user and the password is empty). |
| Key param | The query param name, for `Key in a query param`. |
| API key or user, Password | The credentials. The password is for `Basic auth, user and password`. |
| Extra params | One `key=value` per line, sent with every request. In a JSON body, use dots for nested keys (`location.country=de`). A value that is valid JSON (`true`, `5`, `["a"]`) is sent as JSON. |
| Response format | `Raw HTML`, or `JSON`. |
| HTML path | For a JSON response, the dot path to the HTML. |
| HTML is base64 encoded | Turn on when the API returns the HTML base64 encoded. |
| Page status from | Where the status of the product page is: the response status, a response header, or a JSON path. |
| Page status header or path | The header name or the JSON path. |
| Timeout (seconds) | The request timeout. Empty uses the app default. |
| Each request costs money | On by default. Turn it off for a free or self-hosted service. See [Paid providers](#paid-providers). |
| Allowed store options | The option keys a store may set, separated by commas. See [Provider options](#provider-options). |

#### Custom proxy

The proxy provider fetches the page with the normal HTTP service, but sends the
request through an HTTP proxy. Its settings are **Host**, **Port**, **Username**,
**Password** and **Verify TLS**. Enter the host without `http://`. Only HTTP
proxies are supported, not SOCKS.

**Verify TLS** is on by default. Turn it off only when the proxy intercepts TLS,
which many proxy services do. A proxy bills by traffic, so PriceBuddy does not
treat it as a paid provider.

##### Proxy recipes

These are the settings for common proxy services. Check the vendor docs if the
details have changed, and for any value marked below.

| Service | Host | Port | Username and password | Verify TLS |
|---|---|---|---|---|
| IPRoyal residential | `geo.iproyal.com` | `12321` | Your proxy user and password. Country and session targeting go in the password. | On |
| Bright Data | `brd.superproxy.io` | Check the vendor docs. Port 33335 is the one we have seen. | The zone user and password from the Bright Data dashboard. | Off, or install the Bright Data CA certificate |
| Oxylabs realtime | `realtime.oxylabs.io` | `60000` | Your API user and password. | Off |
| ScrapingBee proxy mode | `proxy.scrapingbee.com` | `8886` | The username is your API key. The password is the options, for example `render_js=False`. | Off |
| Scrapfly proxy mode | `proxy.scrapfly.io` | `7777` | The password is your API key. Check the vendor docs for the username. | Off |

The host and port of ZenRows (`proxy.zenrows.com:8001`) are not confirmed, so
check the vendor docs before you use it.

### Use a provider for a store

Edit the store and pick the provider by its name as the **Scraper service**. Only
providers that are on are listed. A store that already uses a provider that is
later turned off keeps showing it as "not enabled", and its scrapes fail with a
clear error until you turn the provider on again. You cannot delete a provider
that a store uses.

API keys are stored encrypted with the app key (`APP_KEY`). If the app key
changes, the stored keys cannot be decrypted. The provider still shows as on,
but its scrapes fail with an error that asks you to enter the API key again.
Edit the provider in **Settings > Scraping > Scraper providers**, enter the key again and save.

#### Provider options

Some providers take options per store, for example a country or a switch for
JavaScript rendering. Enter them under **Provider options**, one `key=value` per
line. The list under the box shows the keys the provider accepts. A key that is
not on the list is ignored, and PriceBuddy writes a warning to the log. The box
is hidden for a provider that has no store options.

| Provider | Store options |
|---|---|
| ScrapingBee | `render_js`, `premium_proxy`, `country_code` |
| ZenRows | `js_render`, `premium_proxy`, `proxy_country` |
| ScraperAPI | `render`, `premium`, `country_code` |
| Scrapfly | `render_js`, `asp`, `country` |
| Firecrawl | `location.country`, `proxy` |
| Custom fetch API | The keys in **Allowed store options** |

#### Paid providers

Every request to a paid provider costs vendor credits. A provider is paid when
it is not a proxy, and a custom fetch API is paid unless you turn off **Each
request costs money**. To limit the cost:

- Only an admin can put a store on a paid provider, or move a store off one.
  Other users see the paid providers greyed out.
- Only an admin can change the [provider options](#provider-options) of a store
  on a paid provider, because options such as a premium proxy or JavaScript
  rendering raise the cost of each request. Other users see the box greyed out,
  and the API rejects the change. Any user can change the options of a store on
  a free provider.
- A test scrape by a user who is not an admin can only use the provider the
  store already has. It cannot try another paid provider.
- A paid provider gets one attempt for each scrape. The **Max scrape attempts**
  setting does not apply to it, so a failed page is not requested again straight
  away. The delayed retries of a failed product still apply, and each retry
  costs credits.

#### Product API stores

A product API returns the product data, not a page. When you pick one as the
scraper service, the form sets the title, price, image and availability
strategies to [Schema.org](#schema-org-json-ld), because the provider builds a
Schema.org product from the response. Picking the provider again sets them back
to Schema.org. You can still change a strategy. A **JSON Path** strategy reads the
raw JSON that the API returned.

The price is a plain number, so the store locale is not used to read it.
AI self-healing is off for a store that uses a product API, because there is
no page to repair.

Product sources keep the HTTP and browser services. They cannot use a scraper
provider.

#### AI and scraper providers

[AI self-healing](#ai-self-healing) works for stores that use a provider that
returns HTML. It does not move a store off its provider. It fetches pages in two
ways:

- When the AI agent fetches the page to work out new selectors, it uses the normal
  HTTP service, or the browser service when the page needs one. It does not use
  the provider.
- Before it changes a store, self-healing scrapes another product of the same
  store to check that the current config still fails there. That check goes
  through the store's provider. On a [paid provider](#paid-providers) it costs
  one request of vendor credits each time.

#### Security notes

PriceBuddy checks the target URL and every redirect against private hosts, so a
store cannot make it reach your local network. Two things are outside that check:

- A proxy on your own network resolves the target host itself, so a DNS
  rebinding attack is possible. Only point a store at a proxy you trust.
- A self-hosted renderer such as FlareSolverr or Browserless follows redirects
  itself, so PriceBuddy cannot check them. Keep these services off networks
  that hold private services.

## Auto store creation

PriceBuddy can auto create stores for you given only the product URL. This works by
attempting to scrape the page and extract the price via common strategies. After a 
successful strategy is found the store will be created.

This will not work with all stores, but it does work for most. It will only use the
Curl based HTTP request to get the page contents for performance reasons.

If auto creation fails, try manually creating the store and using the API scraper or
more custom strategies.

## Testing a store

When editing a store, use **Test** to try a product URL and see exactly what the
current strategies extract. Results are shown in a comparison table (title,
price, image, availability, shipping and more) so you can confirm each field before
saving. You can switch the [scraper service](#scraper-service) and re-test, and —
if an [AI provider](/settings.html#ai-providers) is configured — use **Compare
with AI** to see what AI extracts from the same page alongside the scraped
values.

## AI price extraction

If an [AI provider](/settings.html#ai-providers) is configured, you can enable
**AI price extraction** per store. When a normal scrape finds no price, AI reads
the page and tries to recover one.

It is purely additive: it only fills a genuine gap, never overrides a scraped
price, skips items detected as out of stock, and only accepts a confident
result. You can optionally choose a specific provider for the store.

## AI self-healing

When a store's strategies stop working (for example the site changes its
markup), **AI self-healing** can propose fresh selectors to repair the store
config — and can even bootstrap a new store from just a product URL. PriceBuddy
tries deterministic heuristics first and only escalates to the AI provider when
needed.

Before it changes a store, self-healing checks the current config against
another in-stock product of the same store that has a price. If the config
still finds a title and price there, the store is not broken. The failing page
is probably unavailable or removed, so self-healing leaves the config unchanged.

From the store [test](#testing-a-store) view you can run **Heal with AI** to
preview a proposed fix and apply or discard it; nothing is saved until you choose
to. Self-healing can be turned off per store with **Disable AI self-healing for
this store**.

Requires an [AI provider](/settings.html#ai-providers) with the *Healing*
feature enabled.

## AI hints

Some stores have quirks that AI cannot see from one page. Use **AI hints** in the
store's **Scraper** settings to tell AI about them in short plain text. For example:

- The offer has two prices. The first price is the current price. The second price is the old price.
- Only the first offer block is the buy box. The other blocks are deals from other sellers.

AI price extraction and AI self-healing get the hints with their instructions. The
store's **Notes** stay private and AI does not get them. The limit is 1,000 characters.
The API reads and writes the hints as `settings.ai_hints`.

## Sharing a store

If you create a store and want to share it with others, you can export the store as
JSON by clicking the "Share" button. You can then give this JSON to others and they
can import it into their PriceBuddy instance.

An export includes the key of the store's scraper service and the provider it uses,
such as ScrapingBee. A built-in service, `http` or `api`, is always kept on import
and shows no warning. The rules below apply only to provider keys.

When you import a store, it keeps its provider only
when your PriceBuddy has an instance with the same key and the same provider. In
every other case, such as a key you do not have or a different provider, the store
uses the default HTTP service and shows a warning that names the missing provider.
Ask an admin to add the provider or to pick one for the store.

An export from before provider instances has no provider. Its key is kept only
when it is the original provider key, such as `scrapingbee`. Any other key gets
the default service and a warning.

A matching key does not mean the same endpoint, so check that your provider is
the service you expect.

The export leaves out the store's [price adjustments](#price-adjustments), because tax
and shipping depend on where the buyer lives. An import ignores them too. The shipping
strategy is part of the export.
