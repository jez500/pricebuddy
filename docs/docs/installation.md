# Installation

Docker is the recommended way to install PriceBuddy. The Docker image includes every
dependency, and the `docker-compose.yml` file starts the app, a MySQL database and the
browser based scraper.

The images are on Docker Hub: [PriceBuddy](https://hub.docker.com/r/jez500/pricebuddy)
and [SeleniumBase Scrapper](https://hub.docker.com/r/jez500/seleniumbase-scrapper).

## Quick start

```shell
mkdir pricebuddy
cd pricebuddy
wget https://raw.githubusercontent.com/jez500/pricebuddy/main/docker-compose.yml
touch .env
docker compose up -d
```

The first start makes a random password for the admin user and prints it in the log.
Find it with:

```shell
docker compose logs app | grep "Creating new user"
```

Open `http://localhost:8080` in your browser and sign in:

* Email: `admin@example.com`
* Password: the password from the log

To choose the password yourself, set `APP_USER_PASSWORD` in `docker-compose.yml` before
the first start. PriceBuddy does not accept `admin`, the password that older versions of
`docker-compose.yml` set, and makes a random password instead.

Before you start, read `docker-compose.yml` and check the ports, passwords and
environment variables. The first start creates the database tables, the default stores
and the admin user. `APP_USER_EMAIL` and `APP_USER_PASSWORD` set the admin user only
on this first start.

Create the `.env` file before the first start. Without it, Docker creates a directory
called `.env`, and the app shows a 500 error.

## Next steps

1. Add your first product: select **Add product** and paste a product URL.
2. Check the [settings](/settings.html): your default locale and currency, the
   notification services, and optionally an AI provider.
3. Turn on the notification methods you want: edit your user under **Users**. See
   [notifications](/users.html#notifications).
4. If a store does not work straight away, read [stores](/stores.html).

## Updating

Pull the new images and recreate the containers:

```shell
docker compose pull
docker compose up -d
```

The app runs the database migrations and rebuilds its caches when it starts.
If startup logs a cache-clearing warning, restore the configured cache backend and run
`docker compose exec app php artisan optimize:clear` and
`docker compose exec app php artisan cache:clear` to remove any stale caches.
If the app container is stopped, restore the cache backend first, start the app with
`docker compose up -d app`, and confirm the migration retry and provider-instance reconciliation
complete in the app logs before opening the application.
If the product price-cache rebuild logs a warning, restore cache writes and run
`docker compose exec app php artisan buddy:regenerate-price-cache`.

If the app container stops while building Laravel caches (for example, `optimize`,
`icons:cache`, `config:cache`, `route:cache`, or `event:cache` fails), database
initialization may already be complete and the normal app container will not stay
running for `docker compose exec`. Fix the cause of the failing command, then run it
in a one-off container that bypasses the startup script. Check the database first:

```shell
(
    services=$(docker compose config --services) || exit $?
    if printf '%s\n' "$services" | grep -Fxq database; then
        docker compose up -d database || exit $?
        docker compose ps database || exit $?
    else
        echo "No 'database' service is defined; checking the configured external database."
        docker compose run --rm --no-deps --entrypoint php app artisan migrate:status || {
            status=$?
            echo "Could not reach the configured database; verify DB_HOST, DB_PORT, credentials, and network access before continuing." >&2
            exit "$status"
        }
    fi
)
```

Then replace `route:cache` below with the command that failed (or use `optimize` to
rebuild the standard Laravel caches), and restart the app:

```shell
docker compose run --rm --no-deps --entrypoint php app artisan route:cache
docker compose up -d app
docker compose logs --tail=100 app
```

## Other ways to deploy

### One-click deploy on Railway

[![Deploy on Railway](https://railway.com/button.svg)](https://railway.com/deploy/pricebuddy)

The [Railway template](https://railway.com/deploy/pricebuddy) runs the `jez500/pricebuddy`
image with MySQL and the `seleniumbase-scrapper` service on a private network. Each
deployment gets its own `APP_KEY` and admin password. Sign in with `APP_USER_EMAIL` and the
`APP_USER_PASSWORD` value from the variables of the service.

### Installs without Docker

Docker is the supported install path. To run PriceBuddy another way, use
`docker/php.dockerfile` and `docker-compose.yml` as the reference for the services and
PHP extensions that PriceBuddy needs.

The Docker image builds the Laravel caches when it starts. If you install PriceBuddy
another way, run `php artisan optimize` after each install or update. Also run it after
you change `.env`, because the config cache keeps the old values.

The Docker image also rebuilds the price and insights caches of every product when it
starts. Without Docker, run `php artisan buddy:regenerate-price-cache` after each update.
An update can change how these caches are calculated, and a paused product keeps its old
cache until the next rebuild.

## Database

The `docker-compose.yml` file includes a MySQL database. You can use an external database
instead. The Docker image includes the `mysql` and `pgsql` drivers. SQLite is not
supported, because PriceBuddy uses `json` columns. See the
[Laravel database documentation](https://laravel.com/docs/13.x/database#introduction)
for the connection settings.

If the MySQL data folder uses many GB of disk, read
[MySQL uses a lot of disk space](/faqs.html#mysql-uses-a-lot-of-disk-space).

## Persistent storage

The `docker-compose.yml` file has a volume for the database and a volume for the app
storage. The app volume holds logs and uploaded files, so it needs little space.

## Environment variables

The variables in `docker-compose.yml` are enough for most installs. For the other
variables, see [.env.example](https://github.com/jez500/pricebuddy/blob/main/.env.example)
and the [settings](/settings.html) page.

### Interface language

The interface is in English by default. To switch it, set `APP_LOCALE` in `.env`:

* `APP_LOCALE=de` for German
* `APP_LOCALE=fr` for French
* `APP_LOCALE=it` for Italian
* `APP_LOCALE=ar` for Arabic
* `APP_LOCALE=ko` for Korean

The translations are in `lang/<locale>.json`. Text without a translation stays in English.
This setting is separate from the store locale in the settings. The store locale only
controls how PriceBuddy reads and shows prices.

## Reverse proxy configuration

If you are using a reverse proxy (eg nginx) to access the app, you may have issues with
the CSS and JS not loading. This is due to the app not being able to determine the
correct URL to use. You can fix this by setting the `APP_URL` and `ASSET_URL` environment
variables to the correct URL.

Notification links use the **Public Application URL** setting in **Settings**. If it
is left blank, affected email and Discord links use `APP_URL`; they no longer inherit
the web request's host or port. Set **Public Application URL** explicitly when the
public notification origin differs from `APP_URL` (for example, when a reverse proxy
serves PriceBuddy on a different host or port). A successful Discord test confirms the
webhook delivery only; its embedded link uses the configured notification origin.

### HTTPS / SSL-terminating proxies

If your proxy terminates SSL (public HTTPS, but HTTP between the proxy and the
container), the app trusts the proxy's forwarded headers by default (`TRUSTED_PROXIES=*`),
so `X-Forwarded-Proto: https` is honoured and absolute URLs (such as the logout form)
are generated over HTTPS. Ensure your proxy forwards `X-Forwarded-Proto` and, for
HTTPS-only setups, set `SESSION_SECURE_COOKIE=true`.

To restrict which proxies are trusted, set `TRUSTED_PROXIES` to a comma-separated list
of proxy IPs instead of `*`.

### Compression

Turn on gzip or Brotli compression in your proxy. A dashboard or products list can
send several megabytes of HTML. HTML compresses well, so pages load much faster over
a slow connection, such as a VPN from a phone. In nginx, add `gzip on;` and
`gzip_types text/html text/css application/javascript application/json;`.

## Troubleshooting

To see what the app is doing, read the log:

```shell
docker compose exec -it app cat /app/storage/logs/laravel.log
```

To show error details in the browser, set these variables. Turn them off again when you
find the problem, because the error pages can show secrets:

```shell
APP_ENV=local
APP_DEBUG=true
```

See also the [FAQs](/faqs.html).

## Advanced configuration

These settings are for special setups. Most installs do not need them.

### Private and internal hosts

PriceBuddy does not scrape a URL whose host is internal. This includes `localhost`,
private networks such as `192.168.x.x` and `10.x.x.x`, link-local addresses such as
the cloud metadata address `169.254.169.254`, and hostnames that resolve to these
addresses. It stops a user from making the server read internal services.

The HTTP scraper checks each redirect before it follows it. The browser scraper
(**API**) runs in its own container and follows redirects itself. PriceBuddy checks
the page that the browser ends on, and discards the page if that host is internal.
The browser can still send a request to an internal host on the way, but the user
does not see the reply. To stop those requests too, run the scraper container on a
network that cannot reach your internal hosts.

If you track products on a host in your own network, you can allow private hosts:

```dotenv
SCRAPER_ALLOW_PRIVATE_HOSTS=true
```

> **Warning:** with this setting, every user who can add a product or a store can make
> the server send requests to your internal network. Use it only if you trust all users.

This setting applies only to scraping. A user's own Discord webhook must always be on a
public host. To send Discord notifications to a host in your own network, set the
**Default webhook URL** in the Discord section of **Settings**. Only an admin can set it.

### URL matching

PriceBuddy decides whether two URLs point at the same product page by building a
normalised key: the host without `www.`, the path, and any query parameters that are not
known tracking noise. The defaults live in `config/url_matching.php` and cover the common
networks (`utm_*`, `gclid`, `fbclid`, Amazon's `ref_`/`pd_rd_*`, and so on).

If a store you track uses a tracking parameter that is not covered, append to the list:

```dotenv
URL_MATCHING_TRACKING_PARAMS_EXTRA=mystoreparam,anotherparam
URL_MATCHING_TRACKING_PARAM_PREFIXES_EXTRA=track_
```

Both variables **add to** the defaults rather than replacing them. To remove a default,
edit `config/url_matching.php` directly.

> **Important:** the normalised key is stored on each URL when it is saved. After
> changing either variable, run `php artisan urls:renormalize` to rebuild the stored
> keys. Without it, existing URLs keep the old key and matching will silently miss.
> `urls:renormalize` reads the cached config, so it uses the old values until the
> cache is rebuilt. Do one of these first:
>
> - Docker, variable in `.env`: restart the app container.
> - Docker, variable in the `environment` section of `docker-compose.yml`: run
>   `docker compose up -d`. A restart keeps the old environment, but `up -d`
>   recreates the container with the new one.
> - Without Docker: run `php artisan optimize`.

### Offline recovery for migration failures

Stop at the first migration or cache failure and do not continue normal startup until
that failure is resolved. Back up the database before reconciliating migrated data.

**A stale legacy settings entry can remain in the cache.** Disabling settings caching
alone does not prove that a cached legacy `scraper_providers` entry was removed: the
pending migration verifies the cache directly even in that mode. Restore the configured
cache backend, then use a one-off app container to clear both Laravel caches:

```shell
docker compose run --rm --no-deps --entrypoint php app artisan optimize:clear
docker compose run --rm --no-deps --entrypoint php app artisan cache:clear
```

For Redis or another external cache backend, also restore and verify the backend before
running these commands. Retry the migration only after the cache checks succeed:

```shell
docker compose run --rm --no-deps --entrypoint php app artisan migrate --force
docker compose up -d app
docker compose logs --tail=100 app
```

**A scraper-provider instance conflicts with the legacy block.** Stop all app and
provider-management processes, back up the database, and inspect both copies:

* the `settings` row for `group = 'app'` and `name = 'integrated_services'` may contain
  a `scraper_providers` object;
* `scraper_provider_instances` contains the migrated or previously added instance rows.

Choose the intended configuration for each provider:

* To keep the legacy configuration, retain that provider's key in `integrated_services`
  and reconcile the instance using the legacy provider key. If another instance already
  uses the provider registry's label, rename that instance first. Set `key` and `type`
  to the legacy provider key, set `name` to the provider registry's label (the migration
  derives this name from the registered provider type), copy the legacy `enabled` value
  to the instance's `enabled` column, and put every remaining legacy field in the instance
  `settings` JSON with `enabled` removed. Do not copy the legacy `enabled` field into
  `settings`.
* To keep the existing instance's configuration, retain that instance's settings and remove
  only that provider's legacy key from `integrated_services`, preserving the rest of
  `integrated_services`.

Do not leave both copies with different values for the same provider. After reconciliation,
run the pending migrations and then start the app:

```shell
docker compose run --rm --no-deps --entrypoint php app artisan migrate --force
docker compose up -d app
docker compose logs --tail=100 app
```

**A MySQL interruption can leave `initialization_state` without a migration ledger row.**
Keep the database backup and run the migration repair with the repaired/current image:

```shell
docker compose run --rm --no-deps --entrypoint php app artisan migrate:status
docker compose run --rm --no-deps --entrypoint php app artisan migrate --force
docker compose run --rm --no-deps --entrypoint php app artisan migrate:status
```

The `2026_12_23_000000_track_initialization_completion` migration creates the table when
missing and preserves an existing row. If `migrate:status` still leaves that migration
pending after the table is present, inspect `initialization_state` and the `migrations`
ledger as a last resort. Create the marker only if it is absent: use `completed = false`
for a fresh interrupted install, or `completed = true` for a legacy database that already
contains users, stores, or products. After confirming the marker and table schema, add
only the missing migrations ledger row with a valid batch number, then rerun
`php artisan migrate --force` and the migration status check.

After all migration-status checks succeed, start the app and inspect its startup log:

```shell
docker compose up -d app
docker compose logs --tail=100 app
```
