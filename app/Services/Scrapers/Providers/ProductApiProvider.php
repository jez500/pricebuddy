<?php

namespace App\Services\Scrapers\Providers;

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
     * A readable message for a failed API response. It must not hold a secret.
     */
    public function errorMessage(Response $response): string
    {
        return __(':provider API error (:status)', ['provider' => $this->label(), 'status' => $response->status()]);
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
