# Settings

These are app wide settings that control how PriceBuddy behaves.

Only an admin can open the settings. Go to **System > Settings**. The settings are
in five tabs: **General**, **Scraping**, **Notifications**, **Currency** and **AI**.

## General

### Locale

This is the default locale for the app. The scraper uses it to read the currency
format and to know which currency to use. PriceBuddy also uses it as the default
when you create a store and when it creates a store automatically.

**Locale** - This should match the locale/language of the stores you are scraping.
Eg. `en_US` for English (United States) or `fr_FR` for French.
**Currency** - This should match the currency of the stores you are scraping.
Eg. `USD` for US Dollars or `EUR` for Euros.

NOTE: You can also override this per store. If a product mixes stores with
different currencies, turn on [currency conversion](#currency-conversion), or the
price comparisons and aggregates will compare the raw numbers.

Each store saves its own locale and currency when it is created. If you change
the default later, existing stores keep their old values. To update them, go to
**Stores**, select the stores, and use the bulk action **Set locale and currency**.

### Logging

**Log retention days** - The number of days to keep logs for. You can select 7, 14,
30, 90, 180 or 365 days. The default is `30` days.

## Scraping

### Scrape settings

These settings control how the scraper behaves. The scraper gets the product
details from the product URL.

**Fetch schedule** - A cron expression that defines when prices get auto-updated. 
The default is `0 6 * * *` which is 6am every day. This is the global schedule.
Each product can override it with its own
[check frequency](/products.html#check-frequency-pausing), or you can pause the product.

**Scrape cache ttl** - When a page is scraped, it will be cached for this amount 
of time. This is to prevent scraping the same page multiple times in a short period. 
This value is in minutes with the default of `720` minutes (12 hours). A page that a
price check reads is not kept past the product's next check, so each check gets the
store's current price.

**Seconds to wait before fetching next page** - To avoid being blocked by the
store, we wait this amount of seconds before fetching the next page. The default
is `10` seconds.

**Max scrape attempts** - How many times the scraper tries to get a page before it
stops. The scraper makes these attempts immediately, one after the other. The
default is `3` attempts.

**Max scrape attempts (incl. retries)** - The total number of scrape attempts for a
failed URL, including the first attempt. PriceBuddy makes the retries later, not
immediately. Set it to `1` to disable delayed retries. The default is `3`.

**Minutes between retry attempts** - How long PriceBuddy waits before it retries a
failed URL. The default is `15` minutes.

### SearXNG

[SearXNG](https://github.com/searxng/searxng) is a self-hostable search engine that can be used to research products 
and add them to PriceBuddy. To use this feature, you must have a SearXNG instance and 
PriceBuddy must be able to access it. Additionally SearXNG must be configured to allow
returning results as JSON (See the [SearXNG documentation](https://docs.searxng.org/admin/settings/settings_search.html#settings-search)).

* **SearXng url** - The URL of your SearXNG instance, including the search path.
* **Search prefix** - Text that PriceBuddy adds before each search query. Eg "Buy australia"
  is what I use.
* **Stop after this many priced results** - The search stops when it finds this
  many results that have a price. The default is `10`.
* **Cache duration** - How long PriceBuddy keeps the parsed search results. You can
  select 1, 7, 14, 30, 90, 180 or 365 days. The default is `30` days.
* **How many pages of results to fetch** - SearXNG returns about 30 items for each
  page. Fetch more pages to get more results. More pages make the search slower.
  The default is `1`.

### Scraper providers

A scraper provider is a paid or self-hosted service that gets the product page for
PriceBuddy, for a site that blocks the normal HTTP and browser services. Go to
**Settings > Scraping > Scraper providers** to manage them. See
[Scraper providers](/stores.html#scraper-providers) for the services you can add
and how stores use them.

**The provider list** - Each row is one provider you have added. It shows the
name you gave it, the kind of service, and one detail that tells similar
providers apart, such as the endpoint host of a fetch API or the host and port of
a proxy. On the right it shows how many stores use the provider, a switch to turn
it on or off, and a menu with **Edit** and **Delete**. A problem, such as a key
that cannot be decrypted or a missing setting, shows under the name.

**Add a provider** - Click **Add provider** to open the catalogue. Search by
name, or use the chips to show only fetch APIs, proxies, product data services or
free and self-hosted services. Click **Add** next to a service, give the
provider a name, fill in its settings and save. The provider is on by default.

**Several providers of one kind** - You can add the same kind of service more
than once, for example two custom fetch APIs or two proxies. Give each its own
name so you can tell them apart when you pick one for a store. The catalogue
shows how many of each kind you have added.

**Edit** - Open **Edit** from the row menu to rename a provider or change its
settings. Renaming does not affect the stores that use it. Keys and passwords
show as empty when you edit. Leave the field empty to keep the stored value, or
type a new one to replace it.

**Turn on or off** - The switch saves straight away. Turning off a provider that
stores use is allowed, but those stores fail to scrape until you turn it on
again.

**Delete** - You cannot delete a provider while any store uses it. The message
says how many stores use it. Change those stores to another scraper service
first, then delete the provider.

## Notifications

This is where global notification settings are configured. For a notification service
to work, it must first be enabled, then the appropriate settings added.

**Email** - Configure the SMTP settings for sending emails.

**Pushover** - Configure the Pushover application token for sending push notifications.

**Gotify** - Configure the Gotify server URL and application token. Use the **Test**
button to send a test notification.

**Apprise** - Configure the Apprise API server URL and configuration token. Use the
**Test** button to send a test notification.

**Telegram** - Configure the bot token used to send messages. Create a bot with
[@BotFather](https://t.me/botfather) and paste the token here. Each user then adds
their own chat ID in their account settings. Use the **Test bot token** button to
verify the token is valid.

**Discord** - Optionally configure a default channel webhook URL. Each user can
override this with their own webhook in their account settings. A user's own webhook
must be on a public host. The default webhook can be on your own network. Use the **Test**
button to send a sample message. Product alerts include the product thumbnail when
available, the store, availability, and links to the listing and price history.
Price alerts show the latest and previous prices, the change, and any configured
price or percentage target. Back-in-stock alerts show the last recorded price
and when it was recorded. Prices use the store's currency and locale.

**ntfy** - Optionally configure a server URL (leave blank to use the public
[ntfy.sh](https://ntfy.sh)) and, for protected self-hosted servers, a username and
password. Each user subscribes to their own topic in their account settings.

Note: these are global settings, each user must enable the notification method in their
own account settings. Depending on the notification method, they may also need to configure
additional settings (such as their Telegram chat ID, ntfy topic, or a personal Discord webhook).

## Currency

### Currency conversion

Found under the **Currency** tab. Off by default.

When it is on, prices from stores that use a currency other than the default
currency (see [Locale](#locale)) are converted into the default currency. You can
then compare stores in different countries, and target price and percentage
alerts work across currencies. Lowest prices, sorting, aggregates, charts,
insights and the dashboard all use the converted prices.

Each price is converted with the exchange rate of the day it was found, so the
price history shows what each price was worth at the time. The original price
is shown next to the converted one on product cards, on the product page and in
price alerts. Hover over it to see the rate used.

Stored prices are never changed. Turning conversion off, or changing the
provider or default currency, rebuilds the price caches in the background,
and turning it off shows every price in its store's own currency again.

**Exchange rates** - Where the rates come from:

* **Frankfurter (European Central Bank)** - Free daily reference rates from the
  [ECB](https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html)
  via [Frankfurter](https://frankfurter.dev). About 30 major currencies, no API key.
* **Yahoo Finance** - Free daily rates for most currencies, no API key. This is an
  unofficial API and can rate limit.
* **Manual rates** - Enter how much one unit of each currency is worth in the
  default currency. The same rate is used for every date.

Rates from Frankfurter and Yahoo Finance are fetched every day at 17:00 (app time)
for each currency your stores use, going back to your oldest price (up to a year).
Days without a rate, such as weekends, use the closest earlier rate. Use
**Fetch rates now** to get them straight away, or run:

```shell
php artisan buddy:fetch-exchange-rates
```

The **Rates in use** table lists every currency that needs converting and its
latest rate. It includes the currencies of stores that have no URLs yet. Adding a
store or a URL does not fetch rates:

* With Frankfurter or Yahoo Finance, a new currency gets a rate at the next daily
  fetch, or when you select **Fetch rates now**. Saving these settings also fetches
  rates, but only when you change the conversion settings or the default currency.
* With manual rates, add a rate for the new currency yourself.

A currency without a rate is shown in its own currency and is not converted.

## AI

### AI providers

PriceBuddy can optionally use AI to recover missing prices and repair store
scraping rules. This is disabled by default and only runs once you configure at
least one provider here.

* **Providers** - Click **Add provider** to add one or more providers. Each provider has a type
  (OpenAI, Anthropic, Gemini, [Ollama](https://ollama.com) or OpenAI-compatible), a model, and —
  for cloud providers — an API key. API keys are encrypted at rest. Save the settings
  first. Then use the test button on the provider row to make sure that PriceBuddy
  can reach the provider.
* **Default provider** - Choose which provider is used by default.
* **Extraction provider** and **Healing provider** - Optionally pick a different
  provider for price extraction and for self-healing. Leave the field empty to use
  the default provider. Select **Disable this feature** to turn the feature off.

[Ollama](https://ollama.com) lets you run a model locally with no per-request
cost — set the base URL (e.g. `http://localhost:11434`) and pick a model from the
dropdown. Local models can be slower to respond, so allow a generous timeout.

Use the **OpenAI-compatible** type for a self-hosted server with an OpenAI-style
API, such as llama.cpp, vLLM or LiteLLM. Set the base URL to the server's `/v1`
address (e.g. `http://localhost:8080/v1`) and type the model name. The API key is
optional. This type uses `/v1/chat/completions` and asks for a JSON schema. Do not
use the **OpenAI** type for these servers: it uses `/v1/responses`, and many servers
ignore its JSON format request.

Once a provider is configured, enable the features per store on the
[store](/stores.html#ai-price-extraction) edit page.
