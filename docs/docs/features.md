# Features

## Works with almost any store

Many stores are included by default, but if your favourite store isn't there, 
you can add it yourself.

Stores can be scraped using CSS selectors, regular expressions or JSONPath.

## Compare prices from multiple stores

Add multiple urls to a product to compare prices from different stores
(or even the same store - eg eBay listings).

Stores can use different currencies. Turn on
[currency conversion](/settings.html#currency-conversion) to compare them in your
own currency, using daily exchange rates or rates you set yourself.

Without currency conversion, the product page does not rank in-stock listings in
different currencies. It shows each listing's currency code and says "No verdict:
mixed currencies". An out-of-stock listing in another currency does not block the
verdict. Its row shows its currency code, and its prices stay out of the numbers.

On the product page, **Where to buy** lists the listings from cheapest to dearest.
The cheapest listing is marked **Best value** with a filled Buy button only when
the product is good to buy. Otherwise it is marked **Cheapest here**. Each row has
a Buy button and a menu with **Check now**, **Edit listing** and **Delete listing**.
**Delete listing** names the store and says how many recorded prices it deletes.
On a phone, the bar at the bottom of the screen holds **Buy** and a **More** menu.

When a target price is reached, the target tile names the listing, for example
"Reached at Coles AU ($52.00 pack)".

The product page and the dashboard card give the same verdict and the same reason
for it. The page tabs keep their place in the address (`?tab=insights`), so a
reload or a shared link opens the same tab.

## Availability tracking

PriceBuddy can also track product availability such as in stock, pre-order,
back order, special order, out of stock or discontinued.

Availability is shown next to each product source so you can quickly see
whether the lowest listed option can actually be bought right now.

You can also opt in to **back-in-stock alerts** per product, so you're notified
the moment an out-of-stock item becomes available again.

## Unit pricing

You can compare products by unit price instead of only the shelf price.

This is useful for multi-packs, bundles, and products sold in different
pack sizes. For example, PriceBuddy can show the price per tablet, bag,
or other unit so cheaper-looking bundles do not hide a worse value.

## Tax and shipping

The price on a page is not always the price you pay. A store can swap the tax
its page shows for the tax you pay, and add shipping as a flat fee, free from an
amount, or read from the page. Alerts, history and insights then compare the
checkout price, and each listing can leave shipping out when you combine orders.
See [price adjustments](/stores.html#price-adjustments).

## Flexible scheduling

Prices are fetched automatically on a schedule you control. You can also set a
custom check frequency per product (from every 5 minutes to every 24 hours), or
pause checking on individual products when you don't need them tracked right now.

## Price history

Visualise price changes over time with charts. See the min, max and average prices
Quickly identify trends and decide when to buy.

The low, average and high prices, and the price verdict, use the best price on
each day of the last 12 months. For a product sold in packs, they use the price
per unit, so packs of different sizes compare fairly. A price that is less than
10% or more than 10 times the usual price is treated as a bad scrape and left
out of these numbers. The chart still shows it. A store's latest price from
today or yesterday is always kept, because it is the price you see on the card.

The price meter also leaves out isolated unusual prices, as described under
[Customisable dashboard](#customisable-dashboard). When the 12-month low is one of
them, the 12-month low tile marks it as an unusual reading. When today's price is
itself unusual, the verdict stays and the panel adds a note: "Unusually low. Check
the store page before you buy."

Target price alerts use the price you pay for the pack, not the unit price. The
target tracker on the Insights tab uses the same prices, with no bad-scrape filter,
because the alert checks every price. When no store has the product in stock, the
tracker shows "No listing in stock".

### Price range validation

A store page can sometimes return a wrong price, for example $1 or $5,000 for
a $60 product. To stop these, set **Ignore if under** and **Ignore if over**
under **Price range validation** on the product's Tracking tab. Each limit is
optional. They compare the price you pay for the pack. Enter the limits in your
default currency. When [currency conversion](/settings.html#currency-conversion)
is on, a price from a store in another currency is converted before the check.

When a check finds a price outside the range:

- PriceBuddy does not save the price, so it is not in averages, lows, the chart,
  alerts or the target tracker.
- The check counts as failed. The listing shows in **Needs attention** with the
  reason.

Saved prices do not change. To remove old bad prices, filter the price history
by price and delete them.

## AI-assisted scraping (optional)

PriceBuddy can optionally use an AI provider to help when normal scraping isn't
enough. It's disabled by default — connect a provider under
[Settings → AI providers](/settings.html#ai-providers) to turn it on.

- **AI price extraction** - When a scheduled scrape can't find a price, AI reads
  the page and recovers it. Enabled per store, it only fills a genuine gap and
  skips out-of-stock items.
- **AI self-healing** - When a store's scraping rules stop working, AI proposes
  fresh selectors to repair them, and can even bootstrap a brand new store from
  just a product URL. Can be disabled per store.
- **Bring your own provider** - Works with OpenAI, Anthropic, Gemini, a local
  [Ollama](https://ollama.com) model or an OpenAI-compatible server (llama.cpp,
  vLLM, LiteLLM), so your data and costs stay under your
  control.

See [stores](/stores.html#ai-price-extraction) for how to enable it per store.

## Support for JS rendered sites

A headless browser can be used to scrape sites that require Javascript to render 
the page. This is done via [SeleniumBase](https://seleniumbase.io/) running chrome
in a docker container with a rest api.

## Scraper providers

Some sites block normal scrapers. An admin can connect a scraper provider and pick it
for a store:

- **Fetch APIs** - ScrapingBee, ZenRows, ScraperAPI, Scrapfly, Firecrawl, Context.dev, or your own
  service, such as a self-hosted FlareSolverr.
- **Product APIs** - Scavio returns the product data for Amazon and Walmart products
  without a page.
- **Proxies** - Send the requests of a store through your own HTTP proxy.

You can add the same kind of provider more than once, each with its own name and
settings. PriceBuddy encrypts the keys. Only an admin can pick a paid provider for a
store. See [scraper providers](/stores.html#scraper-providers).

## Organise your products

Tag products to better organise them. Tags can be used to filter products on the
dashboard.

## Customisable dashboard

Arrange the dashboard to suit you. Products are grouped by [tag](/tags.html#tags-on-the-dashboard),
and you can drag to reorder the groups and the products within them, drag a
product from one group to another to re-tag it, and collapse groups you don't
need open. A move to another group replaces the product's tags. A notification
confirms the move and has an **Undo** button.

Use the **Customize** button to show or hide the summary stats and the smart
sections that sit above your groups:

- **Good to buy now** — products with a good or great price verdict
  that a store has in stock.
- **Recently dropped** — products whose price has recently fallen.
- **Needs attention** — listings whose last check failed, or that have no price
  yet. It covers every published product that is not paused, also products that
  are not favourites. A failed check is one that could not read a price or
  confirm the listing is out of stock. The **Needs attention** tab on the
  products list uses the same rule, but it counts products in every status.

When a listing misses a whole scheduled check, its "Checked" time on the
product page shows a warning. This usually means the scheduler or the queue
worker has stopped. Open the system status page from the version number at the
bottom of the sidebar to check them. Paused and unpublished products never show
this warning.

The dashboard groups show your favourite products that have a price or a stock
status. The
**Tracked** count and the **Good to buy now** and **Recently dropped** sections
leave out a product whose listings are all out of stock, because it has no
current price. The **Out of stock** count includes it. On each card, the verdict sets the colour of the badge and
the price meter dot. The text that compares the price with the average stays
neutral.

The card footer gives the reason for the verdict, for example "Lowest price on
record" or "Cheaper than 80% of recorded days". The percentage is the share of
recorded days with a higher price than today, which is the number the verdict
comes from. When a product has listings in different currencies, the card has
no verdict and the footer says "No verdict: mixed currencies".

The price meter needs a range:

- When a product has had only one price, the card shows "Always $X so far" in
  place of the meter.
- With 20 or more days of history, the meter leaves out isolated unusual prices.
  An extreme price is more than 40% below the 5th percentile, or more than 50%
  above the 95th percentile. An extreme price is unusual only when it lasts two
  days or fewer in a row. A sale that lasts longer is a real price and stays in
  the range. The card says how many prices it left out. The price history and the
  insights still include them.
- The product's price range (**Ignore if under** and **Ignore if over**)
  replaces this check on its side. Every price under "Ignore if under" is
  unusual, and every price at or above it is real. Use it to keep a real sale
  that the check marks as unusual. The range applies only when every listing
  has a price factor of 1, because the meter compares unit prices.

The **Has alert** filter shows the products that have an alert set up: a target
price, a price-drop percentage, a back-in-stock alert or an alert for any price
change. The **Price and stock alerts** panel shows the price and stock alerts
sent to you this week. The bell in the topbar counts all of your
notifications.

The watchlist header has a filter button and a **View** menu:

- The filter shows **All**, **Good to buy**, **Pricey**, **Has alert**,
  **Needs attention** or **Paused** products, with a count for each.
- **Group by** groups the products by tag, by verdict, or not at all.
- **Sort** orders them by best deal, biggest drop, name, or your own order.
- **Show as** shows the products as cards, a compact list or an image gallery.
- **Expand all** and **Collapse all** open or close every group.

Each group heading shows the number of products and the lowest price in the group,
for example "from $49.00".

PriceBuddy saves your **Show as** choice. Group, sort and filter go back to their
defaults on each visit. You can drag to reorder only when the products are grouped by
tag, sorted by your own order, and not filtered.

On a phone, the bar at the bottom of the screen holds **Add product** and a
**More** menu. **Check all now** and **Customize** are in the More menu.

Your layout, group order, collapse state and section choices are all saved per
user.

## Multi-user support

Each user has their own products, tags and settings. Great for sharing with others
who want to track their own products.

Users can sign in with your existing identity provider (Pocket ID, Authentik,
Keycloak, etc) using [single sign-on](/users.html#single-sign-on-oidc).

## Notifications

Set a target price or a price-drop threshold per product and get alerted when
it's met. PriceBuddy supports a wide range of notification methods so you can be
reached however you prefer:

- In-app notifications
- Email
- [Pushover](https://pushover.net)
- [Gotify](https://gotify.net)
- [Apprise](https://github.com/caronc/apprise)
- [Telegram](https://telegram.org)
- [Discord](https://discord.com) (via webhooks)
- [ntfy](https://ntfy.sh) (including self-hosted servers)

Each method is enabled globally by an admin, then opted into per user, so
everyone controls how they're notified.

## Modern UI

Support for light and dark mode. Fully mobile friendly and easy to use.

## Languages

The interface is available in English, German, French, Italian and Arabic. An admin sets the
language with `APP_LOCALE`. See [interface language](/installation.html#interface-language).
Translations are welcome. The strings are in `lang/<locale>.json`.

## Integration with SearXNG

Use your instance of [SearXNG](https://github.com/searxng/searxng) to make it 
easier to search for products and add urls within the app.

## Browser extension

The [PriceBuddy Companion](/browser-extension.html) extension for Chrome and Edge puts PriceBuddy
on the product page you are already looking at. Track the product in one click, see how the price
compares to the other stores you track, and tune a store's scrape strategy without leaving the
site.

## Home Assistant

The [Home Assistant integration](/home-assistant.html) puts your deals on your Home
Assistant dashboard. Each product becomes a device with sensors. A deals card and a
product card show your prices. A price drop fires an event that can start any
automation.

## Command line and agents

The [PriceBuddy CLI](/cli.html) gives humans and AI agents scriptable access to your instance:
sync a local mirror, search products, inspect price history, run deal and drop reports, and expose
PriceBuddy to an AI assistant through MCP.

## Open source and self-hostable

PriceBuddy is open source and self-hostable. You can run it on your own server
and have full control over your data. 
