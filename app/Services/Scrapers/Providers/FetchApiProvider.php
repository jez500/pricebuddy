<?php

namespace App\Services\Scrapers\Providers;

use App\Enums\ScraperProviderKind;
use Filament\Forms\Components\TextInput;
use Jez500\WebScraperForLaravel\WebScraperInterface;

/**
 * Base for a service that takes a product URL and returns the page HTML. A
 * preset overrides the declarations below; FetchApiScraper sends the request.
 */
abstract class FetchApiProvider extends AbstractScraperProvider
{
    /** The API URL. It can hold a query string, which is kept. */
    abstract public function endpoint(): string;

    /** GET or POST. */
    public function method(): string
    {
        return 'GET';
    }

    /** `query` sends the params in the query string, `json` in a JSON body. */
    public function requestFormat(): string
    {
        return 'query';
    }

    /** The param that holds the target URL. */
    public function urlParam(): string
    {
        return 'url';
    }

    /**
     * How the key is sent. `query` adds it to the query string as `param`,
     * `basic` sends the key as user and basicPassword(), `basic_key` sends the
     * key as user with an empty password.
     *
     * `none` sends no key.
     *
     * @return array{type: 'none'|'query'|'bearer'|'basic'|'basic_key', param?: string}
     */
    public function auth(): array
    {
        return ['type' => 'bearer'];
    }

    public function apiKey(): ?string
    {
        $key = $this->setting('api_key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    public function basicPassword(): ?string
    {
        $password = $this->setting('password');

        return is_string($password) && $password !== '' ? $password : null;
    }

    /**
     * Static params sent with each request. Dot keys (`location.country`) make
     * nested objects in a JSON body.
     *
     * @return array<string, mixed>
     */
    public function extraParams(): array
    {
        return [];
    }

    /** `raw` uses the response body as the HTML, `json` reads it from htmlPath(). */
    public function responseFormat(): string
    {
        return 'raw';
    }

    /** The dot path to the HTML in a JSON response. */
    public function htmlPath(): ?string
    {
        return null;
    }

    /** True when the HTML is base64 encoded. */
    public function htmlBase64(): bool
    {
        return false;
    }

    /**
     * Where the status of the target page is: the API response status, a
     * response header (`name`), or a JSON path (`name`).
     *
     * @return array{type: string, name?: string}
     */
    public function targetStatus(): array
    {
        return ['type' => 'response'];
    }

    protected function kind(): ScraperProviderKind
    {
        return ScraperProviderKind::FetchApi;
    }

    protected function monogram(): string
    {
        return 'FA';
    }

    protected function colour(): string
    {
        return '#0F766E';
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

    /**
     * A value for a JSON body: text that is valid JSON (true, 5, ["a"]) becomes
     * that JSON value, any other text stays a string.
     */
    public static function jsonValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $decoded = json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE && ! is_string($decoded) ? $decoded : $value;
    }

    public function makeScraper(): WebScraperInterface
    {
        return new FetchApiScraper($this);
    }
}
