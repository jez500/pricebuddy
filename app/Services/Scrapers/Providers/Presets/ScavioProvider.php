<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\ProductApiProvider;
use Filament\Forms\Components\TextInput;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Scavio (https://scavio.dev) reads Amazon and Walmart products by ID. Amazon
 * has no stock flag, but the API gives no price when nobody sells the item, so
 * a missing price means out of stock. Walmart gives `out_of_stock`.
 */
class ScavioProvider extends ProductApiProvider
{
    public const string BASE_URL = 'https://api.scavio.dev';

    public const string WEBSITE = 'https://scavio.dev';

    /**
     * The default request timeout in seconds. Product lookups take longer than a page fetch.
     */
    public const int DEFAULT_TIMEOUT = 90;

    /**
     * Amazon marketplaces the API serves, keyed by the amazon.* domain suffix.
     */
    public const array AMAZON_COUNTRIES = [
        'com' => 'us',
        'ca' => 'ca',
        'com.mx' => 'mx',
        'com.br' => 'br',
        'co.uk' => 'gb',
        'de' => 'de',
        'fr' => 'fr',
        'it' => 'it',
        'es' => 'es',
        'nl' => 'nl',
        'com.be' => 'be',
        'se' => 'se',
        'pl' => 'pl',
        'com.tr' => 'tr',
        'ae' => 'ae',
        'sa' => 'sa',
        'eg' => 'eg',
        'in' => 'in',
        'co.jp' => 'jp',
        'cn' => 'cn',
        'sg' => 'sg',
        'com.au' => 'au',
    ];

    protected const string AMAZON_ASIN_PATTERN = '~/(?:dp|gp/product|gp/aw/d|o/ASIN|exec/obidos/ASIN)/([A-Z0-9]{10})(?:/|$)~i';

    protected const string WALMART_ITEM_PATTERN = '~^/ip/(?:[^/]+/)?(\d+)/?$~';

    public function typeKey(): string
    {
        return 'scavio';
    }

    public function typeLabel(): string
    {
        return 'Scavio';
    }

    public function description(): string
    {
        return __('Reads Amazon and Walmart products by ID.');
    }

    protected function monogram(): string
    {
        return 'SC';
    }

    protected function colour(): string
    {
        return '#0891B2';
    }

    /** @return list<string> */
    protected function sites(): array
    {
        return ['Amazon', 'Walmart'];
    }

    protected function docsUrl(): ?string
    {
        return self::WEBSITE;
    }

    protected function pricingUrl(): ?string
    {
        return 'https://scavio.dev/pricing';
    }

    protected function signupUrl(): ?string
    {
        return 'https://scavio.dev/signup';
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
        $path = (string) parse_url($url, PHP_URL_PATH);

        if (str_starts_with($host, 'amazon.')) {
            $country = self::AMAZON_COUNTRIES[substr($host, strlen('amazon.'))] ?? null;

            if ($country !== null && preg_match(self::AMAZON_ASIN_PATTERN, $path, $matches) === 1) {
                return [
                    'method' => 'POST',
                    'endpoint' => '/api/v1/amazon/product',
                    'json' => ['asin' => strtoupper($matches[1]), 'country' => $country],
                ];
            }

            return null;
        }

        if ($host === 'walmart.com' && preg_match(self::WALMART_ITEM_PATTERN, $path, $matches) === 1) {
            return [
                'method' => 'POST',
                'endpoint' => '/api/v1/walmart/product',
                'json' => ['product_id' => $matches[1]],
            ];
        }

        return null;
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
            'title' => 'data.title',
            'price' => 'data.price',
            'currency' => 'data.currency',
            'availability' => 'data.out_of_stock',
            'image' => ['data.images.0', 'data.image'],
            'description' => ['data.description', 'data.short_description'],
        ];
    }

    public function unsupportedUrlMessage(): string
    {
        return __(':provider does not support this URL. Supported: Amazon and Walmart (walmart.com) product pages.', ['provider' => $this->label()]);
    }

    public function errorMessage(Response $response, ?string $detail): string
    {
        $status = $response->status();
        $replace = ['provider' => $this->label(), 'status' => $status];

        $message = match ($status) {
            401 => __(':provider API rejected the key (401), check the API key in the scraper provider settings', $replace),
            402 => __(':provider API credits are used up (402), top up at :url to resume checks', [...$replace, 'url' => self::WEBSITE]),
            429 => __(':provider API rate limit reached (429), try again later', $replace),
            404 => __(':provider API could not find this product (404)', $replace),
            default => __(':provider API error (:status)', $replace),
        };

        return $detail === null
            ? $message
            : __(':message: :detail', ['message' => $message, 'detail' => $detail]);
    }
}
