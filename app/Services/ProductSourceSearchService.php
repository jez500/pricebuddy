<?php

namespace App\Services;

use App\Dto\StandardStrategyDto;
use App\Enums\ProductSourceType;
use App\Models\ProductSource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Jez500\WebScraperForLaravel\Exceptions\DomSelectorException;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Jez500\WebScraperForLaravel\WebScraperApi;
use Jez500\WebScraperForLaravel\WebScraperInterface;
use Psr\Log\LoggerInterface;

class ProductSourceSearchService
{
    protected LoggerInterface $logger;

    protected ?string $htmlMemoryCache = null;

    public bool $logErrors = true;

    protected array $keys = [
        'list_container',
        'product_title',
        'product_url',
    ];

    public function __construct(protected ProductSource $source)
    {
        // @pun-ignore-next-line analyse/undefined/method -- withContext is valid.
        $this->logger = Log::channel('db')->withContext(['source' => $source->getKey()]);
    }

    public static function new(ProductSource $source): self
    {
        return resolve(static::class, ['source' => $source]);
    }

    public function makeScraper(string $query): WebScraperInterface
    {
        $options = $this->resolveScraperOptions();
        $cookies = $this->resolveCookies();

        $scraper = WebScraper::make($this->source->scraper_service)
            ->from($this->buildSearchUrl($query))
            ->setUseCache(false)
            ->setOptions($options);

        if ($scraper instanceof WebScraperApi) {
            $scraper->setScraperApiBaseUrl(config('price_buddy.scraper_api_url', 'http://scraper:3000'));
        }

        if ($cookies !== null) {
            $scraper->setCookies($cookies);
        }

        return $scraper;
    }

    /**
     * Resolve scraper options, falling back to linked store options for online stores.
     *
     * Strips the reserved `url` option so settings cannot override the URL checked by GuardedWebScraperApi.
     *
     * @return array<string, mixed>
     */
    protected function resolveScraperOptions(): array
    {
        $sourceOptions = $this->source->scraper_options;

        if ($this->source->type !== ProductSourceType::OnlineStore) {
            return $this->filterReservedOptions($sourceOptions);
        }

        $store = $this->source->store;
        $storeOptions = $store !== null ? $store->scraper_options : [];

        return $this->filterReservedOptions(array_merge($storeOptions, $sourceOptions));
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function filterReservedOptions(array $options): array
    {
        $filtered = [];

        foreach ($options as $key => $value) {
            if (strtolower((string) $key) !== 'url') {
                $filtered[$key] = $value;
            }
        }

        return $filtered;
    }

    protected function resolveCookies(): ?string
    {
        if ($this->source->type !== ProductSourceType::OnlineStore) {
            return null;
        }

        $store = $this->source->store;

        if ($store === null || $store->cookies === null || $store->cookies === '') {
            return null;
        }

        return $store->cookies;
    }

    public function search(string $query): Collection
    {
        $strategy = data_get($this->source, 'extraction_strategy', []);
        $items = $this->getList($query);

        try {
            // For each result, instantiate a new scraper and extract the title and url.
            return $items->map(function ($item) use ($strategy) {
                $itemScraper = WebScraper::http()->setBody($item);

                return [
                    'title' => $this->extractValue($itemScraper, $strategy['product_title'], 'product_title'),
                    'url' => $this->scrapeUrl($itemScraper, $strategy),
                    'content' => $item,
                ];
            })
                ->reject(fn ($item) => empty($item['title']) || empty($item['url']))
                ->values();
        } catch (DomSelectorException $e) {
            $this->errorLog($e->getMessage());

            return collect();
        }
    }

    public function getHtml(string $query): ?string
    {
        if (! is_null($this->htmlMemoryCache)) {
            return $this->htmlMemoryCache;
        }

        $cacheKey = $this->htmlCacheKey($query);
        $cached = cache()->get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $this->htmlMemoryCache = $cached;
        }

        $scraper = $this->makeScraper($query)->get();
        $body = (string) $scraper->getBody();

        // Keep only a good page. A failed fetch is not cached or reused, so getList()
        // fetches again and logs the error, and a later request can recover.
        if ($body === '' || $scraper->getErrors() !== []) {
            return $body;
        }

        // Cache the page for 5 minutes to prevent multiple scrapes.
        cache()->put($cacheKey, $body, now()->addMinutes(5));

        return $this->htmlMemoryCache = $body;
    }

    protected function htmlCacheKey(string $query): string
    {
        $payload = json_encode([
            'updated_at' => (string) $this->source->updated_at,
            'scraper_service' => $this->source->scraper_service,
            'url' => $this->buildSearchUrl($query),
            'query' => $query,
            'options' => $this->resolveScraperOptions(),
            'cookies' => $this->resolveCookies(),
        ], JSON_THROW_ON_ERROR);

        return 'product_source_search:html:'.md5($payload);
    }

    public function getList(string $query): Collection
    {
        $strategy = data_get($this->source, 'extraction_strategy', []);

        // Reuse the page that getHtml() fetched, so the debug view shows the HTML
        // that the items came from, and the page is not fetched a second time.
        if ($this->htmlMemoryCache !== null) {
            return $this->scrapeOption(WebScraper::http()->setBody($this->htmlMemoryCache), $strategy['list_container']);
        }

        $scraper = $this->makeScraper($query)->get();

        if ($errors = $scraper->getErrors()) {
            $this->errorLog('Error scraping Product Source search result page', [
                'store_id' => $this->source->getKey(),
                'errors' => $errors,
            ]);

            return collect();
        }

        return $this->scrapeOption($scraper, ($strategy['list_container']));
    }

    public function buildSearchUrl(string $query): string
    {
        return str_replace(':search_term', urlencode($query), $this->source->search_url);
    }

    /**
     * Extract a single value from a slot, applying prepend/append (and regex /
     * schema.org handling) via the shared StrategyExtractor. Returns null and
     * logs if the selector is invalid, so one bad item does not abort the search.
     *
     * @param  array<string, mixed>  $slot
     */
    protected function extractValue(WebScraperInterface $scraper, array $slot, string $field): ?string
    {
        $dto = StandardStrategyDto::fromArray($slot);

        if ($dto === null) {
            return null;
        }

        try {
            return StrategyExtractor::extract($scraper, $dto, $field);
        } catch (DomSelectorException $e) {
            $this->errorLog('Error extracting field from search result item', [
                'field' => $field,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }

        return null;
    }

    protected function scrapeOption(WebScraperInterface $scraper, array $options, bool $multiple = false): Collection
    {
        $type = data_get($options, 'type');
        $value = data_get($options, 'value');

        $value = match ($type) {
            'selector' => ScrapeUrl::parseSelector($value),
            default => [$value]
        };

        $method = ScrapeUrl::getMethodFromType($type);

        try {
            // Return a collection of values.
            return call_user_func_array([$scraper, $method], $value);
        } catch (DomSelectorException $e) {
            $this->errorLog('Error scraping URL', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }

        return collect();
    }

    protected function scrapeUrl(WebScraperInterface $scraper, array $strategy): ?string
    {
        $url = $this->extractValue($scraper, $strategy['product_url'], 'product_url');

        // A regex reads the HTML source, where the & in an address is &amp;.
        if ($url !== null && data_get($strategy, 'product_url.type') === 'regex') {
            $url = html_entity_decode($url);
        }

        if (! empty($strategy['product_url']['url_decode'])) {
            $url = urldecode((string) $url);
        }

        return $url;
    }

    protected function errorLog(string $message, array $data = []): void
    {
        if (! $this->logErrors) {
            return;
        }

        $this->logger->error($message, $data);
    }
}
