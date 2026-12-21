# Store recipes

Most stores work with the default settings. PriceBuddy finds the strategies when you add
the first product of a store (see [auto store creation](/stores.html#auto-store-creation)).
This page collects tips for the stores that need more than that.

Each recipe is an edge case for one retailer. To learn how the store settings work, read
[stores](/stores.html) first.

## Store presets

PriceBuddy includes presets for some countries. A new installation adds the presets
for the country in `DEFAULT_STORES_COUNTRY`. The default, `all`, adds every preset. To add
the presets of a country to an existing installation, run:

```bash
docker compose exec app php artisan buddy:create-stores <country>
```

The countries are `australia`, `india`, `south-africa` and `usa`. The command adds only new
stores. With `--update`, it also replaces the settings of the preset stores that you have.
This overwrites your changes to those stores.

The presets are in
[database/seeders/Stores](https://github.com/jez500/pricebuddy/tree/main/database/seeders/Stores).
Pull requests that add stores are welcome.

## International

### AliExpress

AliExpress blocks most plain HTTP requests. Use
[AliExpress API](https://github.com/jez500/aliexpress-api), a self-hosted service that gets
the product data for PriceBuddy. Its `/pricebuddy` endpoint returns an HTML page with
Schema.org product data.

1. Start AliExpress API. Follow the steps in its
   [README](https://github.com/jez500/aliexpress-api#run-it).
2. In PriceBuddy, add a [scraper provider](/stores.html#add-a-provider) of type
   **Custom fetch API**, with the settings below.
3. Edit the AliExpress store. Set **Scraper service** to the new provider.
4. Set the strategies for price, title and image to **Schema.org metadata**.
5. Use **Test** on the store to check a product URL before you add it.

| Setting | Value |
|---|---|
| Endpoint | `http://<host>:8000/pricebuddy` |
| Method | `GET` |
| Request format | `Query params` |
| URL param | `url` |
| Authentication | `None`. If you set `API_KEY` in AliExpress API, use `Key in a query param`, with **Key param** `api_key`. |
| Response format | `Raw HTML` |
| Each request costs money | Off |

The default **Authentication** is `Bearer token`, so change it. Replace `<host>` with an
address that the PriceBuddy container can reach. `localhost` in the container is not your
Docker host.

AliExpress API uses the AliExpress Affiliate API when you give it a key. Without a key, it
loads each product in a headless browser, which takes about 5 to 10 seconds. To set up the
key, the currency and the country, read the AliExpress API
[README](https://github.com/jez500/aliexpress-api#settings).

## India

### Flipkart and Amazon India

The India preset adds Flipkart and Amazon India, with prices in Indian rupees
(`INR`). Flipkart loads product details with JavaScript, so it uses the browser
based API scraper. Keep the `scraper` service running for Flipkart. Amazon India
uses the HTTP scraper. The `india` [preset](#store-presets) adds both stores.

## South Africa

### Takealot

Takealot loads product details with JavaScript, so it requires the browser based
API scraper. HTTP auto store creation cannot detect its price from the initial
page HTML. The `south-africa` [preset](#store-presets) adds it.

If Takealot already exists, run the preset command with `--update` to replace its
configuration with the preset. This overwrites any custom settings for that store.
The preset uses `en_ZA`, prices in South African rand (`ZAR`), and a five second
wait for product details to load. Keep the `scraper` service running and use
**Stores → Takealot → Test** to check a product URL before adding it.

### GeeWiz

GeeWiz sits behind Cloudflare, which rejects plain HTTP requests, so it requires
the browser based API scraper. The preset reads the product's Schema.org data
(title, price, image and availability) and uses `en_ZA` with South African rand
(`ZAR`). Keep the `scraper` service running and use **Stores → GeeWiz → Test**
to check a product URL before adding it.

The `south-africa` [preset](#store-presets) adds it.

If a GeeWiz store was previously auto-created from a product URL, it keeps
matching `geewiz.co.za` first (the oldest matching store wins), so the new preset
will not be used for products already linked to it. The `--update` option only
updates a store whose slug is `geewiz`. An auto-created store has a different slug,
so the command creates a second store and leaves the old one unchanged. Instead,
copy the preset's strategy and scraper settings onto the existing store. Do not
delete a store that has tracked URLs.

## Add a recipe

Add a recipe when a store needs settings that PriceBuddy cannot find itself. Put it under
the heading of its country, with the store name as the heading. Give:

* the scraper service and the strategies that work
* the locale and the currency
* the problem that the recipe solves, such as a Cloudflare block or a price that loads
  with JavaScript
* how to test the store
