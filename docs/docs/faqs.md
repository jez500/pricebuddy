# Frequently asked questions

## I get the incorrect price when scraping a store

If the problem is with one retailer, check [store recipes](/store-recipes.html) first.

This can happen for a few reasons and generally shouldn't be considered a bug in 
PriceBuddy.

### The store scraping strategy is incorrect

This is more often a problem when a store is auto created as it just attempts some 
common strategies until it get one that looks like it works (but could be incorrect). 
Troubleshooting steps are editing the store, adjusting the strategy and testing it 
until you get the expected price.

### The store has changed their website

This is a common problem with scraping. If a store used to work but does not any more,
it is likely that the store has changed their website. Troubleshooting steps are editing
the store, adjusting the strategy and testing it until you get the expected price.

### You have the wrong locale or currency settings

Different regions use different formats for currency and language. If you have the wrong
locale or currency settings, the price will be incorrect. When a store is auto created, 
it will use the default locale and currency (see settings page). If a specific store uses
a different locale or currency, you can override it in the store settings.

### The store is blocking PriceBuddy

PriceBuddy is a scraper and as such, it can be blocked by stores. PriceBuddy tries to
help with this by acting like a real human (eg changing user agent, waiting between, 
requests etc) but some stores are very aggressive with blocking. If you suspect this is
the case, try accessing the store in a browser and see if you are blocked.

### The store uses JavaScript to render the page

Some stores use JavaScript to render the page, this means that the values you want to
scrape (eg price) are not in the HTML but are added after the page has loaded. PriceBuddy
supports browser base scraping for this, but it is slower and more resource intensive, 
but may be the only option for some stores. You can change the scraper service in the
store settings. 

The browser based scraper has many settings available: [docs here](https://github.com/jez500/seleniumbase-scrapper).
Consider adjusting timeouts, sleep settings, etc. In extreme cases you could use user
defined JavaScript to extract the price (you would need to mount the scripts in the
scrapper container and reference them in the store settings).

### The store requires authentication to view prices

Some stores require you to be logged in to view prices. PriceBuddy does not currently
support this, potentially you could use the browser based scraper with custom scripts
to work around this but is very untested.
    
Eg mount the script in the scrapper container and reference it in the store settings:
```
user-scripts=/store-x-post-load-script.js
```

### The store uses geo-blocking or geo-pricing

The store may require you to select a language or region before you can view prices.
This is often stored in the user session rather than the url. The best fix to this
is to try and find a direct link to the product that bypasses the region selection.

## The price is right, but it's not what I pay at checkout

PriceBuddy saves the price shown on the product page. Checkout can add to it: a store
in another country may show its own country's tax and charge yours, and many stores add
shipping. Set the store's [price adjustments](/stores.html#price-adjustments) so
PriceBuddy saves the price you pay instead. If you usually combine orders at a store, a
listing can [ignore shipping](/products.html#ignore-shipping).

## The image is not displaying on the dashboard

The image is fetched when the product is first scraped, if the image is not displaying, 
it could be for the same reasons as the price not displaying. You can always set the
image manually by editing the product and adding the image url

## Products are not displaying on the dashboard

The dashboard shows only your favourite products that have a price or a stock status.

* To add a product to the dashboard, edit the product and turn on **Favourite**.
* If a favourite product does not show, it has no price or stock status yet. Open the
  product and check its listings. The products list shows every product.
* Check the watchlist filter. A filter such as **Good to buy** hides the other products.

## Can I share my stores with other users?

Yes! If you edit a store, you will see a "Share" button. This will generate the JSON
for the store which could be shared with others. To import a store, go to the stores
page and click "Import" and paste the JSON.

## MySQL uses a lot of disk space

MySQL 8 writes binary logs (`binlog.000001`, `binlog.000002` and so on) by default
and keeps them for 30 days. PriceBuddy does not need them, and they can use many GB
of disk. The `docker-compose.yml` turns them off with `command: --skip-log-bin`
on the `database` service.

Without binary logs you cannot do a point-in-time recovery from them. If your backups
use the binary logs, remove `command: --skip-log-bin` and keep logging on. Use the
`PURGE BINARY LOGS` command below to control the disk use instead.

If your `docker-compose.yml` is older and does not have this line:

1. Add `command: --skip-log-bin` to the `database` service.
2. Run `docker compose up -d` to recreate the database container.

MySQL does not remove the old log files when logging is off. Removing them is optional.
It frees the disk space, but it also removes the recovery history in those files.
To remove them:

```shell
docker compose exec database sh -c 'rm -f /var/lib/mysql/binlog.*'
```

Do not delete these files while binary logging is still on. In that case, remove
them through MySQL instead. This command removes the logs that are older than now.
It keeps the log that MySQL is writing to:

```shell
docker compose exec database mysql -uroot -proot -e "PURGE BINARY LOGS BEFORE NOW();"
```

These commands use the root password from the default `docker-compose.yml`.
Change `-proot` if you use a different password.
