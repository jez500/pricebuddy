<?php

namespace App\Services\Scrapers\Providers;

use App\Enums\ScraperProviderKind;
use Filament\Forms\Components\TextInput;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Jez500\WebScraperForLaravel\WebScraperInterface;

/**
 * Base for a structured product API: the service takes a product ID from the
 * URL and returns the product as JSON, not the page HTML. A preset declares the
 * request and a field map; ProductApiScraper sends the request and builds a
 * schema.org Product from the field map.
 */
abstract class ProductApiProvider extends AbstractScraperProvider
{
    /**
     * The API request for a product URL, or null when the URL is not supported.
     * The endpoint is relative to the base URL of request().
     *
     * @return array{method: string, endpoint: string, query?: array<string, mixed>, json?: array<string, mixed>}|null
     */
    abstract public function requestFor(string $url): ?array;

    /**
     * The HTTP client with the base URL, the auth and the timeout.
     */
    abstract public function request(): PendingRequest;

    /**
     * JSON paths in the response for each product field. A list holds paths to
     * try in order, the first filled path wins.
     *
     * @return array{title: string, price: string, currency?: string, availability?: string, image?: string|list<string>, description?: string|list<string>}
     */
    abstract public function fieldMap(): array;

    public function returnsHtml(): bool
    {
        return false;
    }

    public function returnsNumericPrice(): bool
    {
        return true;
    }

    public function supportsUrl(string $url): bool
    {
        return $this->requestFor($url) !== null;
    }

    /**
     * True when the product is out of stock. When the response has a value at
     * the `availability` path, a truthy value means out of stock. Without one (no
     * path, or the response does not have it), a missing price means out of stock.
     *
     * @param  array<array-key, mixed>  $data  The decoded API response.
     */
    public function isOutOfStock(array $data): bool
    {
        $availability = $this->fieldMap()['availability'] ?? null;
        $stockValue = is_string($availability) && $availability !== '' ? data_get($data, $availability) : null;

        if ($stockValue !== null) {
            return (bool) $stockValue;
        }

        return data_get($data, $this->fieldMap()['price']) === null;
    }

    /**
     * JSON paths in an error response that can hold a readable error detail.
     * The first string found is used.
     *
     * @return list<string>
     */
    public function errorDetailPaths(): array
    {
        return ['error.message', 'error', 'message', 'detail'];
    }

    /**
     * A readable message for a failed API response.
     *
     * @param  string|null  $detail  The error detail from errorDetailPaths(). ProductApiScraper
     *                               removes the secrets from it before it shortens it, so
     *                               use this text, not the raw response body.
     */
    public function errorMessage(Response $response, ?string $detail): string
    {
        $replace = ['provider' => $this->label(), 'status' => $response->status()];

        return $detail === null
            ? __(':provider API error (:status)', $replace)
            : __(':provider API error (:status): :detail', [...$replace, 'detail' => $detail]);
    }

    /**
     * The message for a URL that requestFor() does not support.
     */
    public function unsupportedUrlMessage(): string
    {
        return __('This scraper provider cannot read this URL');
    }

    public function apiKey(): ?string
    {
        $key = $this->setting('api_key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    protected function kind(): ScraperProviderKind
    {
        return ScraperProviderKind::ProductData;
    }

    protected function monogram(): string
    {
        return 'PD';
    }

    protected function colour(): string
    {
        return '#475467';
    }

    public function settingsFields(): array
    {
        return [
            TextInput::make('api_key')
                ->label(__('API key'))
                ->password()
                ->required(),
        ];
    }

    public function secretFields(): array
    {
        return ['api_key'];
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey());
    }

    public function makeScraper(): WebScraperInterface
    {
        return new ProductApiScraper($this);
    }
}
