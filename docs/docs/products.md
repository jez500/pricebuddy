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

The product's edit page groups its settings in tabs: **Product**, **URLs** (the
product's URLs, where you can edit or remove them), **Alerts** and **Tracking**.
The **URLs** tab shows each listing's pack size, last price and the result of its
last check, for example "Checked 2h ago" or "Check failed". Changes to listings
save straight away. **Save changes** saves the other tabs.

Use **Notes** on the **Product** tab to keep rich text with the product, for example
compatibility details, bundle preferences or buying decisions. On the product page,
**Details** shows a **View notes** link that opens the notes. Price checks and
archiving do not change the notes. The API reads and writes them as `notes`, in HTML.

To add many URLs at once, paste up to 50 URLs into **Add URL** on the product page,
one URL per line. A single URL is added straight away. When you add more than one URL,
PriceBuddy skips URLs that are not valid, that repeat in
the list, or that the product already has. It adds the other URLs in the background,
so the queue worker must be running. When a URL cannot be added, for example because
the page has no price, you get a "URL not added" notification.

## Unit pricing

When a product comes in different pack sizes, you can add a **Price factor**
to a URL so PriceBuddy also shows the unit price. The field is under **More settings**
on every form that adds or edits a URL.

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
[fetch schedule](/settings.html#scrape-settings). You can override this per product, on the
**Tracking** tab of the product's edit page:

* **Check frequency** - Pick a custom interval (from every 5 minutes up to every
  24 hours) for an individual product. Leave it empty to follow the global
  schedule. Checks are staggered slightly to avoid hammering a store, and very
  short intervals may get you blocked, so use them sparingly.
* **Pause checks** - Temporarily stop checking a product without deleting it.
  Paused products are skipped by both the global schedule and any custom
  frequency, and are clearly marked on the dashboard. You can pause or resume
  many products at once with the bulk actions. To see only paused products, use
  the **Paused** tab on the products list or the **Paused** filter on the dashboard.
* **Ignore if under** and **Ignore if over** - Set a price range for the product.
  A check that finds a price outside this range saves no price and shows as failed.
  Leave a field empty for no limit. **Ignore if over** must be more than **Ignore if
  under**. Both compare the price you pay for the pack. Saved prices do not change.
  See [Price range validation](/features.html#price-range-validation).

## Products list tabs

The products list has tabs that show a part of your products:

* **All** - Every product.
* **Good to buy** - A good or great price verdict, and a store has the product in stock.
* **At lowest price** - The current price is the lowest price on record.
* **Pricey** - A pricey or "wait" verdict.
* **Has alert** - The product has a target price, a price drop, a back in stock
  alert or an any price change alert.
* **Needs attention** - The product is not paused, and a listing failed its last
  check or has no price yet.
* **Paused** - The product is paused.

## Availability

When supported by a store, PriceBuddy will also show the availability of each URL.
This helps you tell the difference between the cheapest price and the best option
that is actually available to buy.

Possible availability states include:

* In stock
* Pre-order
* Back order
* Special order
* Out of stock
* Discontinued

Availability only changes when PriceBuddy can read the product page. If a check
fails, for example because the store is down or returns an error page, the URL
keeps its last availability and the check counts as a scrape error. An out of
stock URL is only marked as in stock again when PriceBuddy finds a price for it,
so a failed check never sends a back-in-stock alert.

## Variants

Many products come in sizes, colours or other options, and each one can have its
own stock and price. A store page often says the product is in stock when only some
sizes are. To track the one you want, set a **variant** on the URL. Stock and price
then come from that variant, not from the page as a whole.

The variant fields are under **More settings** on every form that adds or edits a URL,
including **Add URL**. Turn on the **More settings** switch to show them. The switch is
on already when the URL has a variant, a price factor other than 1, or **Ignore
shipping** switched on. On the create product page, **More settings** also holds
**Create a store if none matches**.

* **Type the values**, for example `Small`, `Black` or `55"`. Each value must match one
  of the variant's options, so `Small` and `Black` together only match the small black
  one. A value must match a whole option: `Small` does not match `X Small`. Case,
  hyphens and spaces don't matter, so `x-large` and `XLarge` both match `X Large`.
* **Or click Detect variants** to scrape the URL and pick from the variants it finds,
  for example "Small · Out of Stock · 38.99". Picking one also saves its ID (such as
  its SKU) so that exact variant is tracked. Changing the URL clears the detected
  variants and the saved ID.

Typed values work across stores, so you can add the same values to many URLs at once
with **Add URL** or the API. The same page can be added to a product more than once
for different variants.

When the values match more than one variant, for example `Small` in three colours, the
URL is in stock when any of them is, at the lowest in-stock price.

When the store lists variants but not yours, the URL is out of stock, because many
stores remove sold out variants from the page.

When the store doesn't list any variants, the scrape fails. PriceBuddy records no
price, leaves the stock status as it was and sends no alerts. Set up the store's
[variants strategy](/stores.html#variants-strategy) to fix it.

Back in stock notifications are sent when the tracked variant comes back. Changing the
variant on a URL updates its stock straight away without sending one. If the new
variant's stock can't be found on the page, the change isn't saved and the URL keeps
tracking the old variant.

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

Open the **History** tab of a product to inspect its individual recorded prices.
The tab is shown to the owner of the product.
The table shows raw readings, so deleting a row does not remove every reading on
the same day. Choose a listing to filter amounts in its store's currency, and use
the inclusive date range to narrow the selection.

You can also use these filters:

* **Minimum recorded price** and **Maximum recorded price** - Show only the prices in this range.
* **Only show changes** - Show only the readings where the price changed.
* **Unusual prices only** - Show only the prices that the price meter left out as unusual.

The product page shows a link when it leaves out unusual prices. The link opens the
**History** tab with **Unusual prices only** on.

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

You can set up notifications for a product. PriceBuddy notifies you when the price
of the product drops below a certain price. This allows you to get the best deal on
the product without having to constantly check the price yourself.

Unavailable items do not trigger price alerts until they have a valid current
price again.

When the store has [price adjustments](/stores.html#price-adjustments), the alert
compares the price you pay with your target, and a second line shows what that price
is made of, such as `(page €324.80 + €10.92 tax + €7.65 shipping)`.

Notifications require the following settings:

#### Product settings

Set these on the **Alerts** tab of the product's edit page. The tab shows the
cheapest in-stock price today and the 12-month low, so you can choose a target.

* **Target price** - The price must be equal or less than this value for the
  notification to be sent. It compares the price you pay, not the unit price.
* OR **Price drop** - The price must be this percentage less than the first price
  recorded for the notification to be sent.
* **Back in stock** - Get notified when a tracked URL for this product
  becomes available again after being out of stock. This is independent of the
  price thresholds above.
* **Any price change** - Get notified every time the price of a tracked
  URL goes up or down from its previous price. This is independent of the price
  thresholds above. It is useful when you monitor the prices of competitors.

#### Global settings

A notification method configured, eg email smtp settings.

#### User settings

The user has enabled notification methods they want.

#### Testing your notification setup

The **Notifications** panel on the **Overview** tab of a product lists the alerts set
on the product, for example the target price or back in stock. Use **Edit** in the
panel to change them.

Each alert has a **Test** button, to check that alerts actually reach you without
waiting for a real price change. PriceBuddy sends a sample of that alert (titled
"Test: ...") for the product to you, through every notification method that is
enabled globally and in your account settings. You can send 5 tests each minute.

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

## Prices with tax and shipping

When a store has [price adjustments](/stores.html#price-adjustments), its prices are the
price you pay, with tax and shipping added, rather than the price on its page. They are
marked with `*`: hover over or tap the `*` to see what the price is made of. Target
prices, alerts, history and insights all use the price you pay. With a price factor,
the unit price includes the tax and shipping too.

### Ignore shipping

Shipping is charged per order, so it may not apply to how you buy an item: in bulk, or
together with other things from the same store. Edit the URL, open **More settings**,
and switch on **Ignore shipping** to leave shipping out of that listing's price. Tax adjustments still apply.
The switch is only shown when the store adds shipping, and the URL list marks the
listing with "No shipping".

When shipping would have cost something, the breakdown says so, such as
`€324.80 + €10.92 tax · shipping not counted`. Turning the switch on or off asks which
prices it applies to, the same choice as [changing a store's adjustments](/stores.html#applying-changes-to-past-prices),
and the change is applied straight away. PriceBuddy keeps the shipping read from the
page even while it is ignored, so turning the switch off counts it again.

## On a phone

On a phone, the bar at the bottom of every create, edit and settings form holds
the form's **Save changes** or **Create** button and a **More** menu with the other
actions. When you leave a form with unsaved changes, PriceBuddy asks you to confirm.
