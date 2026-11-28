# Products

A product is a single item that you want to track the price of. This could be a 
pair of shoes, a book, or a computer. Basically, anything that that has a product
webpage that you can visit.

Products are unique to the user who has added it, so you will only see the products
that you have added to your account.

## Product URLs

A Product can have many URLs. Each URL is a different place where you can buy the
product. For example, a book might be available on Amazon, Barnes and Noble, and eBay.
All of these URLs would be associated with the same product and would be tracked.

When creating a new product, you start with a product URL. PriceBuddy will use this
URL to get the product details and price. You can then add more URLs to the product.

You can also add a URL to an existing product.

To add many URLs at once, paste up to 50 URLs into **Add URL** on the product page,
one URL per line. A single URL is added straight away. When you add more than one URL,
PriceBuddy skips URLs that are not valid, that repeat in
the list, or that the product already has. It adds the other URLs in the background,
so the queue worker must be running. When a URL cannot be added, for example because
the page has no price, you get a "URL not added" notification.

## Unit pricing

When a product comes in different pack sizes, you can add a **Price Factor**
to a URL so PriceBuddy also shows the unit price.

Example:

* A 34-pack of tablets can use a price factor of `34`
* A bundle of 3 coffee bags can use a price factor of `3`

If you want, you can also add what the product is sold as, such as
`tablets`, `bags`, or `100g`.

PriceBuddy will then show:

* The unit price as the main comparison
* The normal retail price underneath

## Check frequency &amp; pausing

By default every product is checked on the global
[fetch schedule](/settings.html). You can override this per product:

* **Check frequency** - Pick a custom interval (from every 5 minutes up to every
  24 hours) for an individual product. Leave it empty to follow the global
  schedule. Checks are staggered slightly to avoid hammering a store, and very
  short intervals may get you blocked, so use them sparingly.
* **Pause checking** - Temporarily stop checking a product without deleting it.
  Paused products are skipped by both the global schedule and any custom
  frequency, and are clearly marked on the dashboard. You can pause or resume
  many products at once with the bulk actions, and filter the dashboard by
  active/paused.

## Availability

When supported by a store, PriceBuddy will also show the availability of each URL.
This helps you tell the difference between the cheapest price and the best option
that is actually available to buy.

Possible availability states include:

* In Stock
* Pre-Order
* Back Order
* Special Order
* Out of Stock
* Discontinued

Availability only changes when PriceBuddy can read the product page. If a check
fails, for example because the store is down or returns an error page, the URL
keeps its last availability and the check counts as a scrape error. An out of
stock URL is only marked as in stock again when PriceBuddy finds a price for it,
so a failed check never sends a back-in-stock alert.

## Price History

Each URL has a price history. This is a list of prices that the product has been
sold for at that URL. This allows you to see how the price of the product has changed
over time.

When viewing a product the most recent price for each URL is displayed. The prices 
are listed lowest price to highest price. This allows you to quickly see where the
product is cheapest.

If a URL is unavailable and there is no current price, PriceBuddy will show the
availability status instead of displaying a misleading zero price.

Price history charts can also switch between retail price and unit price.

### Remove incorrect readings

Open **Price history** from a product to inspect its individual recorded prices.
The table shows raw readings, so deleting a row does not remove every reading on
the same day. Choose a listing to filter amounts in its store's currency, and use
the inclusive date range to narrow the selection.

Delete one record or select up to 1,000 records for a batch. The confirmation fixes
that selection: prices recorded afterwards are not included. Confirmations expire
after 15 minutes. Deletion cannot be undone.

PriceBuddy recalculates the product's chart, current price and insights automatically.
The tracked URLs, stock status, targets and check schedule are kept. Removing all
readings leaves the product ready for its next normal price check.

## Price trends

For each URL, PriceBuddy will show the price trend compared to the previous price.
This will show you if the price has gone up, down, or stayed the same. This can help
you decide if you should buy the product now or wait for the price to drop.

## Notifications

You can set up notifications for a product. This will email you when the price
of the product drops below a certain price. This allows you to get the best deal on
the product without having to constantly check the price yourself.

Unavailable items do not trigger price alerts until they have a valid current
price again.

Notifications require the following settings:

#### Product settings

* **Notify price** - The price must be equal or less than this value for the 
  notification to be sent.
* OR **Notify percent** - The price must be this percentage less than the initial
  price for the notification to be sent.
* **Notify when back in stock** - Get notified when a tracked URL for this product
  becomes available again after being out of stock. This is independent of the
  price thresholds above.
* **Notify on any price change** - Get notified every time the price of a tracked
  URL goes up or down from its previous price. This is independent of the price
  thresholds above. It is useful when you monitor the prices of competitors.

#### Global settings

A notification method configured, eg email smtp settings.

#### User settings

The user has enabled notification methods they want.

#### Testing your notification setup

Use the **Test notification** button in the header of a product page to check that
alerts actually reach you, without waiting for a real price change. Choose a price
alert or a back-in-stock alert and PriceBuddy sends a sample (titled "Test: ...")
for that product to you through every notification method that is enabled globally
and in your account settings.

The result lists the methods the test was sent through. If a method fails (for
example an SMTP host that is not configured), the error it returned is shown so you
can fix the settings. If nothing is sent, no notification method is enabled for you.
The test does not change any prices or stock status, and is not added to the
notification history.

#### Notification history

Every alert that gets sent (price drops, target prices, back-in-stock and scrape
errors) is recorded under **Notifications** in the System menu. You can browse
your own history, filter by type, open the related product, mark everything as
read, and clear old entries. Recent notifications also appear in the bell menu in
the top bar.
