<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\ProductApiProvider;
use Filament\Forms\Components\TextInput;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Jez500\WebScraperForLaravel\WebScraperInterface;

/**
 * Asin (https://www.asin.dev) reads Amazon products through the account's
 * watchlist. The first scrape adds the product with `POST /products`, which
 * answers once Asin has checked it. Asin then checks it on its own once a day
 * (1 credit per check), and each later scrape reads the latest check: adding a
 * product that is already tracked returns it unchanged, for no credit.
 *
 * AsinScraper turns off the drop alert email of a product that PriceBuddy adds,
 * and reports a check that did not go through as an error.
 */
class AsinProvider extends ProductApiProvider
{
    public const string BASE_URL = 'https://www.asin.dev/api/v1';

    public const string WEBSITE = 'https://www.asin.dev';

    /**
     * The default request timeout in seconds. `wait: true` answers after the
     * first check, which takes up to 45 seconds.
     */
    public const int DEFAULT_TIMEOUT = 60;

    /**
     * Amazon marketplaces Asin serves. The amazon.* domain suffix is the value
     * the API takes.
     */
    public const array MARKETPLACES = ['com', 'co.uk', 'de', 'fr', 'it', 'es', 'ca', 'co.jp', 'com.br', 'com.mx', 'in'];

    protected const string AMAZON_ASIN_PATTERN = '~/(?:dp|gp/product|gp/aw/d|o/ASIN|exec/obidos/ASIN)/([A-Z0-9]{10})(?:/|$)~i';

    public function key(): string
    {
        return 'asin';
    }

    public function label(): string
    {
        return 'Asin';
    }

    public function description(): string
    {
        return __('Reads Amazon products through your :vendor watchlist. The first scrape adds the product, then :vendor checks it once a day for 1 credit. PriceBuddy turns off the drop alert emails of the products it adds. See the docs:', ['vendor' => 'Asin']).' '.self::WEBSITE.'/docs';
    }

    public function settingsFields(): array
    {
        return [
            ...parent::settingsFields(),
            TextInput::make('timeout')
                ->label(__('Timeout (seconds)'))
                ->numeric()
                ->integer()
                ->minValue(1)
                ->default(self::DEFAULT_TIMEOUT),
        ];
    }

    public function requestTimeout(): ?int
    {
        $timeout = $this->setting('timeout');
        $timeout = is_numeric($timeout) ? (int) $timeout : 0;

        return $timeout > 0 ? $timeout : self::DEFAULT_TIMEOUT;
    }

    public function requestFor(string $url): ?array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = str_starts_with($host, 'www.') ? substr($host, 4) : $host;

        if (! str_starts_with($host, 'amazon.')) {
            return null;
        }

        $marketplace = substr($host, strlen('amazon.'));

        if (! in_array($marketplace, self::MARKETPLACES, true)
            || preg_match(self::AMAZON_ASIN_PATTERN, (string) parse_url($url, PHP_URL_PATH), $matches) !== 1) {
            return null;
        }

        return [
            'method' => 'POST',
            'endpoint' => '/products',
            'json' => ['product' => strtoupper($matches[1]), 'marketplace' => $marketplace, 'wait' => true],
        ];
    }

    public function request(): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL)
            ->withToken((string) $this->apiKey())
            ->asJson()
            ->timeout((int) $this->requestTimeout());
    }

    public function fieldMap(): array
    {
        return [
            'title' => 'title',
            'price' => 'price',
            'currency' => 'currency',
            'image' => 'image',
        ];
    }

    /**
     * `in_stock` is true when the product is in stock, the opposite of what the
     * base class expects at the `availability` path. It is null until the first
     * check, and then a missing price means out of stock.
     */
    public function isOutOfStock(array $data): bool
    {
        $inStock = data_get($data, 'in_stock');

        if (is_bool($inStock)) {
            return ! $inStock;
        }

        return data_get($data, 'price') === null;
    }

    /**
     * Why the product in this answer has no usable check, or null when it has
     * one. A check that did not go through leaves the previous price in the
     * answer, so it must not be saved as a new price.
     *
     * @param  array<array-key, mixed>  $data  The decoded API response.
     */
    public function checkProblem(array $data): ?string
    {
        $replace = ['provider' => $this->label()];

        if (data_get($data, 'status') === 'paused') {
            return __(':provider does not check this product because it is paused in your watchlist. Resume it in :provider to get new prices.', $replace);
        }

        $lastError = data_get($data, 'last_error');

        if (is_string($lastError) && $lastError !== '') {
            return match ($lastError) {
                'insufficient_credits' => __(':provider has no credits left to check this product, top up at :url to resume checks', [...$replace, 'url' => self::WEBSITE]),
                'email_not_verified' => __(':provider checks start once the email of your :provider account is confirmed', $replace),
                'product_not_found' => __(':provider found no Amazon product for this ASIN on this marketplace', $replace),
                'amazon_unavailable' => __(':provider could not read Amazon at the last check, try again later', $replace),
                default => __(':provider could not check this product (:reason)', [...$replace, 'reason' => $lastError]),
            };
        }

        if (data_get($data, 'checking') === true && blank(data_get($data, 'title'))) {
            return __(':provider is still checking this product, try again in a minute', $replace);
        }

        return null;
    }

    public function unsupportedUrlMessage(): string
    {
        return __(':provider does not support this URL. Supported: Amazon product pages on :marketplaces.', [
            'provider' => $this->label(),
            'marketplaces' => collect(self::MARKETPLACES)->map(fn (string $suffix): string => 'amazon.'.$suffix)->implode(', '),
        ]);
    }

    public function errorMessage(Response $response, ?string $detail): string
    {
        $status = $response->status();
        $replace = ['provider' => $this->label(), 'status' => $status];

        $message = match ($status) {
            400 => __(':provider API could not read this product link (400)', $replace),
            401 => __(':provider API rejected the key (401), check the API key in the scraper provider settings', $replace),
            402 => __(':provider API requests of the month are used up (402), they start again on the 1st', $replace),
            403 => __(':provider API refused to add this product (403)', $replace),
            429 => __(':provider API rate limit reached (429), try again later', $replace),
            default => __(':provider API error (:status)', $replace),
        };

        return $detail === null
            ? $message
            : __(':message: :detail', ['message' => $message, 'detail' => $detail]);
    }

    public function makeScraper(): WebScraperInterface
    {
        return new AsinScraper($this);
    }
}
