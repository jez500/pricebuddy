<?php

namespace App\Services;

use App\Dto\AvailabilityStrategyDto;
use App\Dto\StandardStrategyDto;
use App\Dto\VariantFilterDto;
use App\Enums\ScraperService;
use App\Enums\ScraperStrategyType;
use App\Enums\StockStatus;
use App\Models\Store;
use App\Services\Helpers\SettingsHelper;
use App\Services\Scrapers\KeepsPage;
use App\Services\Scrapers\Providers\ScraperProvider;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\Scrapers\Providers\ScraperProviderUnavailableException;
use App\Settings\AppSettings;
use Exception;
use Filament\Notifications\Notification;
use GuzzleHttp\Psr7\Uri as Psr7Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use InvalidArgumentException;
use Jez500\WebScraperForLaravel\Exceptions\DomSelectorException;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Jez500\WebScraperForLaravel\WebScraperApi;
use Jez500\WebScraperForLaravel\WebScraperInterface;
use Psr\Log\LoggerInterface;

class ScrapeUrl
{
    public const string SELECTOR_ATTR_DELIMITER = '|';

    public const string SELECTOR_HTML_PREFIX = '!';

    /**
     * For the title and image, limit the length.
     */
    public const int MAX_STR_LENGTH = 1000;

    /**
     * The number of page characters that a failed scrape logs. This is enough to
     * see a captcha or a block page. A whole page can be over 1 MB.
     */
    public const int LOGGED_HTML_LENGTH = 4000;

    /**
     * Splits a title on its last separator, eg the ":" in "Wireless Mouse: Amazon.com.au".
     * A dash only counts when surrounded by whitespace so hyphenated words survive.
     */
    protected const string TITLE_SEPARATOR_PATTERN = '/^(?P<head>.*\S)(?:\s*[|:»·]\s*|\s+[-–—]\s+)(?P<tail>[^|:»·]+?)\s*$/u';

    /**
     * A segment that is nothing but a hostname, eg "Amazon.com.au" or "www.kogan.com".
     */
    protected const string TITLE_DOMAIN_PATTERN = '/^(?:www\.)?[\p{L}\p{N}][\p{L}\p{N}-]*(?:\.\p{L}{2,})+$/u';

    /**
     * How many trailing noise segments to strip from a title before giving up.
     */
    protected const int TITLE_MAX_NOISE_SEGMENTS = 5;

    /**
     * Shortest title we are willing to leave behind after stripping noise.
     */
    protected const int TITLE_MIN_LENGTH = 3;

    /**
     * Marks a scrape result as a soft 404. Read via self::resolveStockStatus() rather
     * than the scraped `availability` value, which a store's match config can override.
     */
    public const string NOT_FOUND_KEY = 'not_found';

    /**
     * Marks a scrape result whose page could not be fetched or read, eg an error
     * response or a timeout. Such a result says nothing about the product.
     */
    public const string SCRAPE_FAILED_KEY = 'scrape_failed';

    /**
     * Marks a scrape result whose page was a block or captcha page sent with a success
     * status. The result also has SCRAPE_FAILED_KEY. Healing treats it like a 403.
     */
    public const string BLOCKED_PAGE_KEY = 'blocked_page';

    /**
     * Marks an error entry that a scraper provider's own API sent (a bad key, used-up
     * credits, a vendor rate limit), not the store. Healing does not treat its status
     * as a store block.
     */
    public const string PROVIDER_ERROR_KEY = 'provider_error';

    /**
     * The stock status and matched variants for a URL that tracks a variant. Read via
     * self::resolveStockStatus() so the store's availability match config can't
     * re-interpret it.
     */
    public const string VARIANT_KEY = 'variant';

    /**
     * Set when a URL tracks a variant but no variant data was found on the page. The
     * scrape then fails closed: no price, no stock change, no alerts.
     */
    public const string VARIANT_ERROR_KEY = 'variant_error';

    /**
     * Every variant found on the page, as arrays, for the variant picker and store test.
     */
    public const string VARIANTS_KEY = 'variants';

    /**
     * The variant filter the scrape was made for (null for the whole page). Set even when
     * the scrape fails, so a result can be checked against the URL's current variant.
     */
    public const string VARIANT_FILTER_KEY = 'variant_filter';

    /**
     * The variant filter in scrape options, given as a VariantFilterDto or an array.
     *
     * @param  array<string, mixed>  $options
     */
    public static function variantFilterFromOptions(array $options): ?VariantFilterDto
    {
        $filter = data_get($options, 'variant');

        if (is_array($filter)) {
            return VariantFilterDto::fromArray($filter);
        }

        return $filter instanceof VariantFilterDto ? $filter : null;
    }

    /**
     * Whether a scrape result says what a tracked variant's stock is: the variant was
     * resolved, or the page is a soft 404. A failed fetch says nothing about it, so it
     * must not change the variant's stock.
     *
     * @param  array<string, mixed>|null  $scrapeResult
     */
    public static function hasVariantResult(?array $scrapeResult): bool
    {
        return data_get($scrapeResult, self::NOT_FOUND_KEY)
            || StockStatus::tryFrom((string) data_get($scrapeResult, self::VARIANT_KEY.'.status')) !== null;
    }

    /**
     * Titles that mean "this page does not exist". A bare "404" is deliberately NOT
     * enough: plenty of real products carry it as a model number (eg "Roland SP-404",
     * "Peugeot 404"), so it only counts alongside error wording or as the whole title.
     */
    protected const string NOT_FOUND_TITLE_PATTERN = '/\bnot\s+found\b|\bdoes\s+not\s+exist\b|\b(?:error|page)\s*[-–—:|]?\s*404\b|\b404\s*[-–—:|]?\s*(?:error|page|not)\b|^\s*404\s*$/i';

    /**
     * Whole-title matches for block and captcha pages. The match is anchored, so a
     * product such as "Access Denied (Blu-ray)" does not match.
     */
    protected const string BLOCKED_TITLE_PATTERN = '/^\s*(?:just a moment\.*|attention required!?(?:\s*\|\s*cloudflare)?|access denied|access to this page has been denied\.?|sorry, you have been blocked|robot check|are you a robot\??|pardon our interruption\.*|please verify you are a human\.?)\s*$/i';

    /**
     * Markup that only block and captcha pages carry: Cloudflare's error panel, the
     * Amazon captcha form, the DataDome captcha frame and the PerimeterX captcha.
     * Cloudflare's challenge script is not on this list, because normal pages load it too.
     */
    protected const string BLOCKED_BODY_PATTERN = '/id=["\']cf-error-details["\']|action=["\'][^"\']*\/errors\/validateCaptcha|captcha-delivery\.com|id=["\']px-captcha["\']/i';

    /**
     * Body markers for a soft 404. Each is anchored to the attribute or key it belongs
     * to so a stray "template-404" in bundled CSS or JSON cannot condemn a real product
     * page.
     */
    protected const string NOT_FOUND_BODY_PATTERN = '/class=["\'][^"\']*\btemplate-404\b|data-page-type=["\']404["\']|"pageType"\s*:\s*"404"|rel=["\']canonical["\'][^>]*href=["\'][^"\']*\/404\/?["\']|href=["\'][^"\']*\/404\/?["\'][^>]*rel=["\']canonical["\']/i';

    protected WebScraperInterface $webScraper;

    protected LoggerInterface $logger;

    protected int $scraperRequestTimeout = 30;

    /**
     * Whether the caller set the request timeout, for example to fit a time budget.
     */
    protected bool $requestTimeoutSetByCaller = false;

    protected int $scraperConnectTimeout = 30;

    protected string $scraperService = 'api';

    protected int $maxAttempts;

    /**
     * The store of the scrape that is under way, set by scrape().
     */
    protected ?Store $scrapeStore = null;

    protected array $keys = [
        'title',
        'description',
        'price',
        'image',
        'availability',
        'shipping',
    ];

    public bool $sendUiNotifications = true;

    public bool $logErrors = true;

    public function __construct(protected string $url)
    {
        // @pun-ignore-next-line analyse/undefined/method -- withContext is valid.
        $this->logger = Log::channel('db')->withContext(['url' => $url]);
        $this->maxAttempts = SettingsHelper::getSetting('max_attempts_to_scrape', 3);
    }

    public static function new(string $url): self
    {
        return resolve(static::class, ['url' => $url]);
    }

    public function setMaxAttempts(int $maxAttempts): self
    {
        $this->maxAttempts = $maxAttempts;

        return $this;
    }

    public function setLogErrors(bool $logErrors): self
    {
        $this->logErrors = $logErrors;

        return $this;
    }

    public function setSendUiNotifications(bool $sendUiNotifications): self
    {
        $this->sendUiNotifications = $sendUiNotifications;

        return $this;
    }

    public function setScraper(string $scraper): self
    {
        $this->scraperService = $scraper;
        $scraper = WebScraper::make($this->scraperService)
            ->setConnectTimeout($this->getConnectTimeout())
            ->setRequestTimeout($this->requestTimeoutFor($this->scraperService));

        if ($this->scraperService === ScraperService::Api->value) {
            /** @var WebScraperApi $scraper */
            $scraper->setScraperApiBaseUrl(
                config('price_buddy.scraper_api_url', 'http://scraper:3000')
            );
        }

        $this->webScraper = $scraper;

        return $this;
    }

    /**
     * The scraper provider for the current store's service, or null for `http`/`api`
     * (and for a service that is not registered).
     */
    public function provider(): ?ScraperProvider
    {
        $service = ($this->scrapeStore ?? $this->getStore())?->scraper_service;

        return is_string($service) ? resolve(ScraperProviderRegistry::class)->get($service) : null;
    }

    /**
     * A readable reason that the store's scraper service cannot make this scrape, or null
     * when it can. Never makes a request.
     */
    protected function serviceProblem(Store $store): ?string
    {
        $service = $store->scraper_service;

        if (in_array($service, ScraperService::values(), true)) {
            return null;
        }

        $provider = resolve(ScraperProviderRegistry::class)->get($service);

        return match (true) {
            ! $provider instanceof ScraperProvider => __('Scraper provider ":key" is not registered', ['key' => $service]),
            $provider->hasUndecryptableSecret() => ScraperProviderUnavailableException::undecryptableSecret($provider->label())->getMessage(),
            ! $provider->isEnabled() => ScraperProviderUnavailableException::notEnabled($provider->key())->getMessage(),
            ! $provider->supportsUrl($this->url) => __('This scraper provider cannot read this URL'),
            default => null,
        };
    }

    public function scrape(array $options = []): array
    {
        $attempt = 0;
        $output = [];
        $maxAttempts = $this->maxAttempts;
        $store = data_get($options, 'store') ?? $this->getStore();
        $this->scrapeStore = $store;

        if ($store && ($problem = $this->serviceProblem($store))) {
            $this->errorLog('Scraper provider cannot make this scrape', [
                'store_id' => $store->getKey(),
                'scraper_service' => $store->scraper_service,
                'error' => $problem,
            ]);

            return [
                'store' => $store,
                'errors' => [['message' => $problem]],
                self::SCRAPE_FAILED_KEY => true,
                self::VARIANT_FILTER_KEY => self::variantFilterFromOptions($options)?->toArray(),
            ];
        }

        // A billed provider charges for each request, so a failed page is not retried.
        if ($this->provider()?->isBilled()) {
            $maxAttempts = 1;
        }

        while ($attempt < $maxAttempts) {
            $attempt++;

            // Don't use cache if previous attempt failed.
            if ($attempt > 1) {
                $options['use_cache'] = false;
            }

            $output = $this->scrapeUrl($options);

            if ($output === false) {
                $attempt = $maxAttempts;
                $output = [];
            }

            if (! empty($output['title'])) {
                break;
            }
        }

        // Already logged by applyVariant(); the caller treats this as a failed scrape.
        if (data_get($output, self::VARIANT_ERROR_KEY)) {
            return $output;
        }

        $availabilityStrategy = data_get($output, 'store.scrape_strategy.availability');
        $isUnavailable = self::resolveStockStatus($output, $availabilityStrategy)->isUnavailable();

        foreach (['price', 'title'] as $required) {
            // Skip price requirement when product is unavailable.
            if ($required === 'price' && $isUnavailable) {
                continue;
            }

            if (empty($output[$required])) {
                $this->errorLog('Error scraping URL '.$attempt.' times', [
                    'attempts' => $attempt,
                    'error' => __('Missing :field when scraping', ['field' => $required]),
                    'scrape_errors' => $output['errors'] ?? [],
                    'scraped_html' => self::truncateForLog((string) ($output['body'] ?? '')),
                ]);
                $this->errorNotification(__('Missing required field: :field', ['field' => $required]));

                return $output;
            }
        }

        return $output;
    }

    /**
     * The store's scraper, ready to get this page.
     */
    protected function scraperFor(Store $store): WebScraperInterface
    {
        $this->setScraper($store->scraper_service);

        $scraper = $this->webScraper->from($this->url)
            ->setCacheMinsTtl(AppSettings::new()->scrape_cache_ttl)
            ->setOptions($store->scraper_options);

        return $store->cookies ? $scraper->setCookies($store->cookies) : $scraper;
    }

    /**
     * Drop the kept copy of this page, so that the next scrape fetches it.
     */
    public function forgetPage(Store $store): void
    {
        $this->scrapeStore = $store;

        // A service that cannot make a scrape has no page to drop. The scrape reports why.
        if ($this->serviceProblem($store) !== null) {
            return;
        }

        $scraper = $this->scraperFor($store);

        if ($scraper instanceof KeepsPage) {
            $scraper->forgetPage();
        }
    }

    protected function scrapeUrl(array $options = []): array|false
    {
        $store = data_get($options, 'store') ?? $this->getStore();
        $useCache = data_get($options, 'use_cache', true);

        if (! $store) {
            $this->errorLog('No store found for URL');
            $this->errorNotification(__('No store found for URL'));

            return false;
        }

        $output = [
            'store' => $store,
            self::VARIANT_FILTER_KEY => self::variantFilterFromOptions($options)?->toArray(),
        ];

        try {
            $scraper = $this->scraperFor($store)->setUseCache($useCache);
            $page = $scraper->get();

            if ($errors = $scraper->getErrors()) {
                $this->errorLog('Error scraping URL', [
                    'store_id' => $store->getKey(),
                    'errors' => $errors,
                ]);
                $this->errorNotification(__('Error scraping URL check logs'));

                $output['errors'] = $errors;
                $output[self::SCRAPE_FAILED_KEY] = true;

                return $output;
            }

            $strategy = $store->scrape_strategy;

            foreach ($this->keys as $key) {
                $slot = $strategy->{$key} ?? null;
                $output[$key] = $slot instanceof StandardStrategyDto
                    ? $this->scrapeOption($page, $slot, $key)
                    : null;
            }

            // A provider that gives the price as a plain number ("1299.99") passes it on
            // as a float, so a store locale such as de_DE does not read the dot as a
            // thousands separator.
            if (is_string($output['price'] ?? null)
                && preg_match('/^\d+(\.\d+)?$/', $output['price']) === 1
                && resolve(ScraperProviderRegistry::class)->get((string) $store->scraper_service)?->returnsNumericPrice()) {
                $output['price'] = (float) $output['price'];
            }

            $imageSlot = $strategy->image ?? null;

            if (filled($output['image'] ?? null) && $imageSlot instanceof StandardStrategyDto && blank($imageSlot->prepend)) {
                $output['image'] = self::resolveAgainstPage(self::stripInvisibleCharacters($output['image']), $this->url);
            }

            $output['body'] = $page->getBody();
            $output['errors'] = $scraper->getErrors();
            $output = $this->applyNotFoundPageGuards($output);

            if ($this->looksLikeBlockedPage($output)) {
                $this->errorLog('Store sent a block or captcha page', [
                    'store_id' => $store->getKey(),
                    'scraped_html' => self::truncateForLog((string) $output['body']),
                ]);

                $output[self::SCRAPE_FAILED_KEY] = true;
                $output[self::BLOCKED_PAGE_KEY] = true;

                return $output;
            }

            $output = $this->applyVariant($output, $store, $options);
        } catch (Exception $e) {
            $this->errorLog('Error scraping URL', [
                'error' => $e->getMessage(),
            ]);

            $output[self::SCRAPE_FAILED_KEY] = true;
        }

        return $output;
    }

    /**
     * Soft 404s still return HTML with a title and often an unrelated dollar
     * amount in banners (e.g. "Orders Over $899!"). Treat those pages as
     * discontinued and drop any scraped price so shipping thresholds are never
     * stored as product prices.
     */
    protected function applyNotFoundPageGuards(array $output): array
    {
        if (! $this->looksLikeNotFoundPage(
            (string) ($output['title'] ?? ''),
            (string) ($output['body'] ?? ''),
        )) {
            return $output;
        }

        $output['price'] = null;
        $output['availability'] = 'https://schema.org/Discontinued';
        $output[self::NOT_FOUND_KEY] = true;

        return $output;
    }

    /**
     * When the URL tracks a variant (eg size "Small"), take stock and price from that
     * variant rather than the page as a whole. Variants are also listed when asked for
     * with the `with_variants` option, for the variant picker and the store test.
     *
     * @param  array<string, mixed>  $output
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function applyVariant(array $output, Store $store, array $options): array
    {
        $filter = self::variantFilterFromOptions($options);

        if (! $filter && ! data_get($options, 'with_variants')) {
            return $output;
        }

        $strategy = $store->scrape_strategy;
        $variants = VariantExtractor::extract($output['body'] ?? null, $strategy->variants, $strategy->availability);

        $output[self::VARIANTS_KEY] = $variants?->map->toArray()->all() ?? [];

        // A soft 404 is discontinued whatever its variants say.
        if (! $filter || data_get($output, self::NOT_FOUND_KEY)) {
            return $output;
        }

        if ($variants === null) {
            $output['price'] = null;
            $output[self::VARIANT_ERROR_KEY] = __('No variant data found for ":variant". Check the store\'s variants strategy.', [
                'variant' => $filter->label(),
            ]);
            $this->errorLog('Error scraping URL variant', [
                'store_id' => $store->getKey(),
                'variant' => $filter->toArray(),
                'error' => $output[self::VARIANT_ERROR_KEY],
            ]);
            $this->errorNotification($output[self::VARIANT_ERROR_KEY]);

            return $output;
        }

        ['status' => $status, 'price' => $price, 'matched' => $matched] = VariantMatcher::resolve($variants, $filter, $store->locale, $store->currency);

        $output[self::VARIANT_KEY] = [
            'status' => $status->value,
            'matched' => $matched->map->toArray()->all(),
        ];

        // Variants that don't list a price share the page price.
        if ($price !== null) {
            $output['price'] = $price;
        } elseif ($matched->isEmpty()) {
            $output['price'] = null;
        }

        return $output;
    }

    /**
     * Whether the page is a block or captcha page in place of the product page. A
     * page with a price is a product page, so only a page without a price is checked.
     *
     * @param  array<string, mixed>  $output
     */
    protected function looksLikeBlockedPage(array $output): bool
    {
        if (filled($output['price'] ?? null) || data_get($output, self::NOT_FOUND_KEY)) {
            return false;
        }

        $body = (string) ($output['body'] ?? '');

        // The title strategy can read another element, so read the page's own <title>.
        $pageTitle = preg_match('/<title[^>]*>(.*?)<\/title>/is', $body, $matches) === 1
            ? html_entity_decode(trim($matches[1]), ENT_QUOTES | ENT_HTML5)
            : '';

        foreach (array_filter([$pageTitle, (string) ($output['title'] ?? '')]) as $title) {
            if (preg_match(self::BLOCKED_TITLE_PATTERN, $title) === 1) {
                return true;
            }
        }

        return $body !== '' && preg_match(self::BLOCKED_BODY_PATTERN, $body) === 1;
    }

    protected function looksLikeNotFoundPage(string $title, string $body): bool
    {
        if ($title !== '' && preg_match(self::NOT_FOUND_TITLE_PATTERN, $title) === 1) {
            return true;
        }

        if ($body === '') {
            return false;
        }

        return preg_match(self::NOT_FOUND_BODY_PATTERN, $body) === 1;
    }

    /**
     * Resolve the stock status for a whole scrape result.
     *
     * A page flagged as a soft 404 is Discontinued whatever the store says. Reading the
     * injected `availability` value alone is not enough: a store with a per-status match
     * config re-interprets it, finds no rule for it and falls back to that config's
     * default (usually InStock), silently undoing the guard.
     *
     * Some stores (e.g. Amazon) drop the price element entirely when a product is out of
     * stock. A store can opt in to reading a page that has a title but no price as
     * OutOfStock, so the product can still be created and healing does not "repair" the
     * price selector onto an unrelated price on the page.
     *
     * @param  array<string, mixed>|null  $scrapeResult
     */
    public static function resolveStockStatus(?array $scrapeResult, ?AvailabilityStrategyDto $availabilityStrategy): StockStatus
    {
        if (data_get($scrapeResult, self::NOT_FOUND_KEY)) {
            return StockStatus::Discontinued;
        }

        // A tracked variant's own status wins over the page.
        $variantStatus = StockStatus::tryFrom((string) data_get($scrapeResult, self::VARIANT_KEY.'.status'));

        if ($variantStatus !== null) {
            return $variantStatus;
        }

        $status = StockStatus::resolveAvailability(data_get($scrapeResult, 'availability'), $availabilityStrategy);

        $store = data_get($scrapeResult, 'store');

        if ($status === StockStatus::InStock
            && $store instanceof Store
            && $store->missing_price_out_of_stock
            && filled(data_get($scrapeResult, 'title'))
            && blank(data_get($scrapeResult, 'price'))) {
            return StockStatus::OutOfStock;
        }

        return $status;
    }

    /**
     * Whether a scrape result says what the product's stock is: it found a price, or the
     * page shows the product as unavailable (including a soft 404). A page that couldn't
     * be fetched says nothing about it, so it must not change the stock. Nor does a page
     * with no price that reads as in stock: an in-stock product page has a price, so this
     * is a broken page or price selector.
     *
     * @param  array<string, mixed>|null  $scrapeResult
     */
    public static function hasStockResult(?array $scrapeResult, ?AvailabilityStrategyDto $availabilityStrategy): bool
    {
        if (blank($scrapeResult) || data_get($scrapeResult, self::SCRAPE_FAILED_KEY)) {
            return false;
        }

        return filled(data_get($scrapeResult, 'price'))
            || self::resolveStockStatus($scrapeResult, $availabilityStrategy)->isUnavailable();
    }

    public function getStore(): ?Store
    {
        $host = Uri::of($this->url)->host();

        if (blank($host)) {
            return null;
        }

        return Store::query()->domainFilter($host)->oldest()->first();
    }

    protected function scrapeOption(WebScraperInterface $scraper, StandardStrategyDto $options, string $field): ?string
    {
        try {
            return StrategyExtractor::extract($scraper, $options, $field);
        } catch (DomSelectorException $e) {
            $this->errorLog('Error scraping URL', [
                'url' => $this->url,
                'error' => $e->getMessage(),
            ]);
            $this->errorNotification($e->getMessage());
        }

        return null;
    }

    /**
     * Remove control and invisible characters, such as a newline, a tab or a zero width
     * space, and trim the value. Joiners stay, because emoji and some scripts need them.
     */
    public static function stripInvisibleCharacters(string $value): string
    {
        return trim((string) preg_replace('/[^\P{C}\x{200C}\x{200D}]+/u', '', $value));
    }

    /**
     * Resolve a relative URL from a page against the URL of that page. An absolute
     * or protocol-relative URL stays as it is.
     */
    public static function resolveAgainstPage(string $value, string $pageUrl): string
    {
        if ($value === '' || str_starts_with($value, '//') || preg_match('/^[a-z][a-z0-9+.-]*:/i', $value)) {
            return $value;
        }

        try {
            return (string) UriResolver::resolve(new Psr7Uri($pageUrl), new Psr7Uri($value));
        } catch (InvalidArgumentException) {
            return $value;
        }
    }

    public static function getMethodFromType(string $type): string
    {
        return match ($type) {
            ScraperStrategyType::Regex->value => 'getRegex',
            ScraperStrategyType::Json->value => 'getJson',
            ScraperStrategyType::xPath->value => 'getXpath',
            ScraperStrategyType::SchemaOrg->value => 'getSchemaOrg',
            default => 'getSelector'
        };
    }

    /**
     * Wrap a user-supplied regex pattern in delimiters if it doesn't already have them.
     *
     * PHP's preg_* functions require pattern delimiters; bare patterns saved in the
     * store strategy config (e.g. `https?://schema.org/(\w+)`) raise a warning and
     * silently return no matches. Picks a delimiter that does not appear in the pattern.
     */
    public static function ensureRegexDelimiters(string $regex): string
    {
        if ($regex === '') {
            return $regex;
        }

        if (self::hasMatchingDelimiters($regex)) {
            return $regex;
        }

        foreach (['#', '~', '%', '@', '!'] as $delimiter) {
            if (! str_contains($regex, $delimiter)) {
                return $delimiter.$regex.$delimiter;
            }
        }

        return '#'.str_replace('#', '\\#', $regex).'#';
    }

    /**
     * Determine whether a pattern is already wrapped in valid PHP regex delimiters.
     *
     * Accepts a known single-char delimiter (/ # ~ % @ ! |) repeated at the end, or
     * an opening paired delimiter ( { [ < closed by its partner ) } ] > — in either
     * case optionally followed by valid modifier letters. A bare pattern that merely
     * starts with a non-alphanumeric char (e.g. `$([0-9.]+)`) is NOT treated as
     * delimited, so it gets wrapped instead of failing preg_* silently.
     */
    private static function hasMatchingDelimiters(string $regex): bool
    {
        if (strlen($regex) < 2) {
            return false;
        }

        $paired = ['(' => ')', '{' => '}', '[' => ']', '<' => '>'];
        $single = ['/', '#', '~', '%', '@', '!', '|'];

        $first = $regex[0];

        if (isset($paired[$first])) {
            $closing = $paired[$first];
        } elseif (in_array($first, $single, true)) {
            $closing = $first;
        } else {
            return false;
        }

        // Walk back over trailing modifier letters to find the closing delimiter.
        $index = strlen($regex) - 1;
        while ($index > 0 && str_contains('imsxADSUXJun', $regex[$index])) {
            $index--;
        }

        // The closing delimiter must sit past the opening one (non-empty body).
        return $index >= 1 && $regex[$index] === $closing;
    }

    public static function parseSelector(string $selector): array
    {
        // If starts with exclamation !, return unsanitized HTML.
        if (str_starts_with($selector, self::SELECTOR_HTML_PREFIX)) {
            $selector = substr($selector, 1) ?: '';

            return [$selector, 'html'];
        }

        // If contains a pipe | extract attribute.
        if (! str_contains($selector, self::SELECTOR_ATTR_DELIMITER)) {
            return [$selector, 'text'];
        }

        // We get the attribute value from the selector assuming format is
        // .selector|attribute
        $parts = explode(self::SELECTOR_ATTR_DELIMITER, $selector);
        $attr = array_pop($parts);

        return [implode(self::SELECTOR_ATTR_DELIMITER, $parts), 'attr', [$attr]];
    }

    protected function errorNotification(string $message): void
    {
        if (! $this->sendUiNotifications) {
            return;
        }

        Notification::make()
            ->title(__('Scrape error'))
            ->body($message)
            ->danger()
            ->send();
    }

    /**
     * The start of a page, with a note that gives the number of characters left out.
     */
    public static function truncateForLog(string $html): string
    {
        $length = mb_strlen($html);

        if ($length <= self::LOGGED_HTML_LENGTH) {
            return $html;
        }

        return mb_substr($html, 0, self::LOGGED_HTML_LENGTH)
            ."\n… [".($length - self::LOGGED_HTML_LENGTH).' characters not logged]';
    }

    protected function errorLog(string $message, array $data = []): void
    {
        if (! $this->logErrors) {
            return;
        }

        $this->logger->error($message, $data);
    }

    public function getRequestTimeout(): int
    {
        return $this->scraperRequestTimeout;
    }

    public function setRequestTimeout(int $scraperRequestTimeout): self
    {
        $this->scraperRequestTimeout = $scraperRequestTimeout;
        $this->requestTimeoutSetByCaller = true;

        return $this;
    }

    /**
     * The request timeout for a service. A provider's own timeout replaces the
     * default, but not a lower timeout that the caller set.
     */
    protected function requestTimeoutFor(string $service): int
    {
        $providerTimeout = resolve(ScraperProviderRegistry::class)->get($service)?->requestTimeout();

        if ($providerTimeout === null) {
            return $this->getRequestTimeout();
        }

        return $this->requestTimeoutSetByCaller ? min($providerTimeout, $this->getRequestTimeout()) : $providerTimeout;
    }

    public function getConnectTimeout(): int
    {
        return $this->scraperConnectTimeout;
    }

    public function setConnectTimeout(int $scraperConnectTimeout): self
    {
        $this->scraperConnectTimeout = $scraperConnectTimeout;

        return $this;
    }

    /**
     * If a scraped field is greater than the max length, return null. This protects the db
     * against incorrect and long strings for url or image, both can't be cropped.
     */
    public static function preSaveMaxLength(?string $value): ?string
    {
        return $value && strlen($value) < self::MAX_STR_LENGTH ? $value : null;
    }

    /**
     * For fields that can be truncated, truncate them, eg title attribute. Like preSaveMaxLength,
     * protect the db from long strings.
     */
    public static function preSaveTruncate(?string $value): ?string
    {
        return Str::limit($value, self::MAX_STR_LENGTH);
    }

    /**
     * Strip the site name noise stores append to product titles, eg the ": Mice: Amazon.com.au"
     * in "Wireless Gaming Mouse (Black): Mice: Amazon.com.au". Only trailing segments that are
     * a bare hostname or the store's own name are removed, so product detail is never lost.
     */
    public static function preSaveCleanTitle(?string $value, ?string $storeName = null): ?string
    {
        if ($value === null) {
            return null;
        }

        $title = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $storeName = $storeName === null ? null : mb_strtolower(trim($storeName));

        for ($i = 0; $i < self::TITLE_MAX_NOISE_SEGMENTS; $i++) {
            if (! preg_match(self::TITLE_SEPARATOR_PATTERN, $title, $matches)) {
                break;
            }

            if (! self::isTitleNoiseSegment($matches['tail'], $storeName)) {
                break;
            }

            if (mb_strlen($matches['head']) < self::TITLE_MIN_LENGTH) {
                break;
            }

            $title = $matches['head'];
        }

        return $title;
    }

    /**
     * Is this trailing title segment site name noise rather than product detail?
     */
    protected static function isTitleNoiseSegment(string $segment, ?string $storeName): bool
    {
        $segment = trim($segment);

        if ($storeName !== null && $storeName !== '' && mb_strtolower($segment) === $storeName) {
            return true;
        }

        return (bool) preg_match(self::TITLE_DOMAIN_PATTERN, $segment);
    }
}
