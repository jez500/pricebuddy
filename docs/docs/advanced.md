# Artisan commands

PriceBuddy is a Laravel app, so it has the
[Artisan CLI](https://laravel.com/docs/13.x/artisan). Most users do not need these
commands, because the Docker image runs the scheduled tasks for you.

This page is about the server commands. For the PriceBuddy CLI that talks to the API, see
[CLI](/cli.html).

## Run a command

With Docker, run a command in the `app` container:

```bash
docker compose exec app php artisan <command>
```

Without Docker, run `php artisan <command>` in the app folder. The examples below show only
the command.

To list every command, run `php artisan list`.

## Stores

### Create or update the store presets

```bash
php artisan buddy:create-stores <country>
```

The countries are `australia`, `india`, `south-africa`, `usa` and `all`. The command adds
the stores that you do not have yet. It does not remove stores.

Add `--update` to also replace the settings of the preset stores that you have. This
overwrites your changes to those stores. See [store recipes](/store-recipes.html#store-presets).

## Prices

### Check all prices now

```bash
php artisan buddy:fetch-all
```

The scheduler runs this command on the schedule in the [settings](/settings.html).
Add `--log` to write the start and the result of each product check to the app log.

### Check the products that are due

```bash
php artisan buddy:fetch-due
```

This command checks the products that have their own check frequency and are due. The
scheduler runs it every minute.

### Update the exchange rates

```bash
php artisan buddy:fetch-exchange-rates
```

This command gets the exchange rates for [currency conversion](/settings.html#currency-conversion)
and rebuilds the price caches when a rate changes. The scheduler runs it every day. Add
`--no-rebuild` to skip the rebuild.

### Rebuild the price caches

```bash
php artisan buddy:regenerate-price-cache
```

PriceBuddy caches the prices and insights of each product. The Docker image rebuilds these
caches when it starts. Run this command after an update if you do not use Docker.

## URLs

### Rebuild the URL match keys

```bash
php artisan urls:renormalize
```

Run this command after you change the tracking parameter lists. See
[URL matching](/installation.html#url-matching).

## Users

### Give a user a role

```bash
php artisan user:assign-role <email> <role>
```

The roles are `admin` and `user`. See [users](/users.html).

## Database

### Set up the database

```bash
php artisan buddy:init-db
```

The Docker image runs this command when it starts. It runs the migrations. When the
database has no `migrations` table, the command treats it as a new database:

1. It drops every table and creates the tables again.
2. It adds the store presets for `DEFAULT_STORES_COUNTRY`.
3. It creates the first user from `APP_USER_EMAIL` and `APP_USER_PASSWORD`. Without a
   password, or with `admin`, it makes a random password and prints it.

Do not point PriceBuddy at a database that holds other data.
