# Development

This page is for people who work on PriceBuddy itself. You do not need it to install or use the app.

PriceBuddy is built with [Laravel](https://laravel.com) and [Filament](https://filamentphp.com).

## Local development

Local development uses [Lando](https://lando.dev). From the project root:

```shell
cp .env.example-dev .env
lando start
lando artisan key:generate
lando restart
```

Use `.env.example-dev`, not `.env.example`. The plain example has no database settings, so Laravel connects to `127.0.0.1` instead of the Lando `database` service. Lando loads `.env` only when it starts, so restart Lando after you change it.

### Useful Lando commands

| Command | What it does |
|---|---|
| `lando artisan <command>` | Run an artisan command. |
| `lando build` | Install npm packages and build the frontend. |
| `lando watch` | Rebuild the theme assets each time a source file changes. |
| `lando clear` | Clear the Laravel caches and the compiled config. |
| `lando xdebug-on` / `lando xdebug-off` | Turn Xdebug on or off. |

Run `lando` with no arguments to see all commands.

## Coding standards and tests

PriceBuddy uses [pun](https://punphp.com/docs) to format, lint and analyse the code. Its config is `pun.toml`. Pun replaces Pint and PHPStan, so do not run those tools.

Fix formatting and lint errors after you edit PHP files:

```shell
lando pun check --fix
```

Check the code before you commit. The check must pass without errors:

```shell
lando pun check
```

`pun check --fix` does not fix static analysis errors. Fix those in the code.

Run the test suite in parallel:

```shell
lando artisan test --parallel
```

CI runs the same checks and the test suite on each pull request.

## Theme overrides

The theme in `resources/scss` restyles Filament through its `fi-*` classes and markup. A Filament upgrade can rename a class or move an element. The rule then stops matching, and no error shows.

`tests/Feature/Filament/ThemeSelectorContractTest.php` guards against this. It reads the compiled theme from `public/build`, so run `lando npm run build` before the test. For each selector that names a Filament class, the test checks that the selector matches the markup of the key pages.

When this test fails after an upgrade:

1. Find the new Filament markup for the rule.
2. Change the selector to match the new markup.
3. Add a selector to `STATE_ONLY` only when the pages cannot render its markup, such as a modal that opens on a click. Write the reason next to it.

Follow these rules when you write an override:

- Prefer the app's own classes (`pb-*`), which you add with `extraAttributes()`, to Filament's classes.
- Prefer state attributes such as `aria-pressed` to Filament's utility classes.
- Do not depend on the element order of Filament markup, such as `> nav` or `> *`.
- Use a supported PHP API when one exists. For example, `App\Filament\Support\BrandButtonComponent` sets the shades of filled brand buttons, and `Field::configureUsing()` sets the hint icon colour.

## Documentation site

This site is built with [VuePress](https://vuepress.vuejs.org) from the `docs` directory. To preview your changes:

```shell
cd docs
npm install
npm run docs:dev
```

To add a page, create a Markdown file in `docs/docs` and add it to the `sidebar` list in `docs/docs/.vuepress/config.js`.

## Docker images

PriceBuddy uses three Docker images:

| Image | Dockerfile | Built by |
|---|---|---|
| `jez500/pricebuddy-base-8.5` | `docker/base.dockerfile` | Hand |
| `jez500/pricebuddy-tests-8.5` | `docker/tests.dockerfile` | Hand |
| `jez500/pricebuddy` | `docker/php.dockerfile` | CI, when a `v*` tag is pushed |

The tests image starts from the base image, and the app image starts from both. Rebuild the base image and then the tests image when the PHP version changes.

### Build the base and tests images

Build each image for `linux/amd64` and `linux/arm64`. Use the `native` buildx builder. It has a separate node for each architecture, so no image is built through QEMU emulation:

```shell
docker buildx build --builder native --platform linux/amd64,linux/arm64 --pull \
  -f docker/base.dockerfile -t jez500/pricebuddy-base-8.5:latest --push docker
docker buildx build --builder native --platform linux/amd64,linux/arm64 --pull \
  -f docker/tests.dockerfile -t jez500/pricebuddy-tests-8.5:latest --push docker
```

If you do not have a `native` builder, use `--builder multiplatform` instead. That builder uses QEMU for the architecture that your machine does not have, so the build is slower.

To create your own `native` builder, add one node for each architecture. Replace `user@arm64-host` with an arm64 machine that you can reach over SSH:

```shell
docker buildx create --name native --node amd64 --platform linux/amd64 unix:///var/run/docker.sock
docker buildx create --name native --append --node arm64 --platform linux/arm64 ssh://user@arm64-host
```

### Release the app image

The app image build stops if the base image has a PHP version below the minimum in `docker/php.dockerfile`. Rebuild the base image before you tag a release.

To release, tag `main` with the next version and push the tag. Replace `v1.0.N` with that version:

```shell
git tag v1.0.N
git push origin v1.0.N
```

CI then builds the app image for `linux/amd64` and `linux/arm64`. It publishes the image as `jez500/pricebuddy:<tag>` and `jez500/pricebuddy:latest`.

## Writing a scraper provider

A scraper provider class is a provider type: it describes a kind of service that
fetches product pages, such as a scraping API or a proxy. Admins add instances of
a type under **Settings > Scraping > Scraper providers**. Each instance is a
database row with its own name, key and settings, and a store picks an instance
as its scraper service. See [Scraper providers](/stores.html#scraper-providers) for
how they work for users.

The code is in `app/Services/Scrapers/Providers`.

### The contract

A provider implements `ScraperProvider`. The main methods are:

| Method | What it does |
|---|---|
| `typeKey()`, `typeLabel()` | The provider type key, such as `scrapingbee`, and its display name. Every provider class must implement both. The type key cannot be `http`, `api`, `extract` or `fake`. |
| `key()`, `label()` | The key saved on a store and the name of the bound instance. The base class supplies both. Do not override them. |
| `description()` | The translated description in the catalogue and the store form. |
| `settingsFields()` | The Filament form fields for the settings. Field names are relative to the provider. |
| `secretFields()` | Names of the settings that hold secrets. PriceBuddy encrypts them and a blank value keeps the stored one. |
| `isConfigured()`, `isEnabled()` | Whether the required settings are filled, and whether the toggle is on as well. |
| `storeOptionKeys()` | The `key=value` options a store may set. Other keys are ignored and logged. An empty list hides the box. |
| `supportsUrl()` | Whether the provider can read this URL. |
| `isBilled()` | Whether each request costs money. Only an admin can put a store on a billed provider, and a billed scrape gets one attempt. |
| `returnsHtml()`, `returnsNumericPrice()` | Whether the result is page HTML, and whether the price is a plain number such as `1299.99`. |
| `requestTimeout()` | The timeout in seconds, or `null` for the app default. |
| `makeScraper()` | Returns the scraper that does the request. |

### The three base classes

All three extend `AbstractScraperProvider`, which gives safe defaults and reads
the saved settings through `setting()`. Secret fields come back decrypted.

- `FetchApiProvider` is for a service that takes a product URL and returns the
  page HTML. You declare the endpoint, the auth and the response format, and
  `FetchApiScraper` sends the request.
- `ProxyProvider` is for an HTTP proxy. The normal HTTP scraper fetches the page
  through the proxy. It is not billed.
- `ProductApiProvider` is for a service that returns product JSON, not a page.
  You declare the request and a field map, and `ProductApiScraper` builds a
  Schema.org product from the response.

### Example: a fetch API preset

This is the ScraperAPI preset. It is all a fetch API provider needs:

```php
<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\FetchApiProvider;

class ScraperApiProvider extends FetchApiProvider
{
    public function typeKey(): string
    {
        return 'scraperapi';
    }

    public function typeLabel(): string
    {
        return 'ScraperAPI';
    }

    public function description(): string
    {
        return __('Fetch pages through ScraperAPI, with optional JavaScript rendering.');
    }

    protected function docsUrl(): ?string
    {
        return 'https://docs.scraperapi.com/';
    }

    public function endpoint(): string
    {
        return 'https://api.scraperapi.com';
    }

    public function auth(): array
    {
        return ['type' => 'query', 'param' => 'api_key'];
    }

    public function storeOptionKeys(): array
    {
        return ['render', 'premium', 'country_code'];
    }
}
```

`FetchApiProvider` has an `api_key` setting, so the preset does not declare any
fields. Other methods you can override are `method()`, `requestFormat()`,
`urlParam()`, `extraParams()`, `responseFormat()`, `htmlPath()`, `htmlBase64()`
and `targetStatus()`. For the "Add provider" catalogue you can also override
`features()`, `docsUrl()`, `pricingUrl()`, `signupUrl()`, `monogram()` and
`colour()`. To add affiliate params to the docs, pricing and sign-up links, add the
type key under `providers` in `config/affiliates.php`. Every user-facing string must use `__()`, and each new
string needs a translation in the `lang` files. Do not translate brand names.

### Register a provider

Register the class with `ScraperProviderRegistry`. The built-in presets are
registered in `AppServiceProvider`. A Composer package registers its own provider
from its service provider:

```php
use App\Services\Scrapers\Providers\ScraperProviderRegistry;

public function boot(): void
{
    $this->app->make(ScraperProviderRegistry::class)->register(MyProvider::class);
}
```

`register()` throws an `InvalidArgumentException` when the key is reserved or
already registered.

### Testing a provider

Tests never call a live vendor API. Fake the HTTP client with `Http::fake()`,
create an enabled instance of the type with test settings, and check the request
and the result. Secret settings are stored encrypted, so encrypt the key as the
settings form does:

```php
ScraperProviderInstance::factory()->type('scraperapi')->enabled()->create([
    'key' => 'scraperapi',
    'name' => 'ScraperAPI',
    'settings' => ['api_key' => Crypt::encryptString('test-key')],
]);

Http::preventStrayRequests();
Http::fake(['api.scraperapi.com*' => Http::response('<html>...</html>', 200)]);

$provider = app(ScraperProviderRegistry::class)->get('scraperapi');
$html = $provider->makeScraper()->setUrl('https://shop.example.com/p/1')->get()->getBody();

Http::assertSent(fn (Request $request): bool => $request['api_key'] === 'test-key');
```

Use the `RefreshDatabase` trait. `tests/Unit/Services/Scrapers/Presets/FetchApiPresetsTest.php`
is a full example.

## Search a product source from code

A [product source](/product-sources.html) is a site that PriceBuddy can search for
products. You can also search a source from PHP code.

### Search one source

```php
use App\Models\ProductSource;

$source = ProductSource::find(1);
$results = $source->search('laptop');

// Results collection contains:
// [
//   ['title' => 'Product Name', 'url' => 'https://...', 'content' => '...'],
//   ...
// ]
```

### Use the search service

```php
use App\Services\ProductSourceSearchService;
use App\Models\ProductSource;

$source = ProductSource::find(1);
$service = ProductSourceSearchService::new($source);

$searchUrl = $service->buildSearchUrl('gaming laptop');
$results = $service->search('gaming laptop');
```

### Query active sources

```php
use App\Models\ProductSource;
use App\Enums\ProductSourceType;

// Get all active sources
$sources = ProductSource::enabled()->get();

// Get active sources by type
$dealsSites = ProductSource::enabled()
    ->where('type', ProductSourceType::DealsSite)
    ->get();
```
