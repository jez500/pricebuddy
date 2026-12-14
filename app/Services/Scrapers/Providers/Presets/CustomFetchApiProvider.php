<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Enums\ScraperProviderCost;
use App\Services\Scrapers\Providers\FetchApiProvider;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;

/**
 * A fetch API that an admin configures in the settings, for a service that has
 * no preset (for example a self-hosted FlareSolverr).
 */
class CustomFetchApiProvider extends FetchApiProvider
{
    public function typeKey(): string
    {
        return 'custom_fetch_api';
    }

    public function typeLabel(): string
    {
        return __('Custom fetch API');
    }

    public function description(): string
    {
        return __('Any API that takes a product URL and returns the page HTML. Set the request and the response format below.');
    }

    protected function cost(): ScraperProviderCost
    {
        return ScraperProviderCost::SelfHosted;
    }

    public function summary(): ?string
    {
        $host = parse_url($this->endpoint(), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : null;
    }

    public function endpoint(): string
    {
        return trim((string) $this->setting('endpoint', ''));
    }

    public function method(): string
    {
        return $this->setting('method') === 'POST' ? 'POST' : 'GET';
    }

    public function requestFormat(): string
    {
        return $this->setting('request_format') === 'json' ? 'json' : 'query';
    }

    public function urlParam(): string
    {
        $param = trim((string) $this->setting('url_param', ''));

        return $param !== '' ? $param : parent::urlParam();
    }

    public function auth(): array
    {
        $type = (string) $this->setting('auth_type', 'bearer');
        $type = in_array($type, ['none', 'query', 'bearer', 'basic', 'basic_key'], true) ? $type : 'bearer';

        return $type === 'query'
            ? ['type' => $type, 'param' => trim((string) $this->setting('auth_param', ''))]
            : ['type' => $type];
    }

    public function apiKey(): ?string
    {
        return $this->auth()['type'] === 'none' ? null : parent::apiKey();
    }

    /**
     * The `key=value` lines of the extra params setting. In a JSON body, a value
     * that is valid JSON (true, 5, ["a"]) is sent as JSON.
     */
    public function extraParams(): array
    {
        $params = [];

        foreach (preg_split('/\R/', (string) $this->setting('extra_params', '')) ?: [] as $line) {
            if (! str_contains($line, '=')) {
                continue;
            }

            [$name, $value] = array_map(trim(...), explode('=', $line, 2));

            if ($name === '') {
                continue;
            }

            $params[$name] = $this->requestFormat() === 'json' ? self::jsonValue($value) : $value;
        }

        return $params;
    }

    public function responseFormat(): string
    {
        return $this->setting('response_format') === 'json' ? 'json' : 'raw';
    }

    public function htmlPath(): ?string
    {
        $path = trim((string) $this->setting('html_path', ''));

        return $path !== '' ? $path : null;
    }

    public function htmlBase64(): bool
    {
        return (bool) $this->setting('html_base64', false);
    }

    public function targetStatus(): array
    {
        $type = (string) $this->setting('target_status_type', 'response');
        $name = trim((string) $this->setting('target_status_name', ''));

        return in_array($type, ['header', 'json'], true) && $name !== ''
            ? ['type' => $type, 'name' => $name]
            : ['type' => 'response'];
    }

    public function requestTimeout(): ?int
    {
        $timeout = (int) $this->setting('timeout', 0);

        return $timeout > 0 ? $timeout : null;
    }

    /**
     * The comma-separated keys of the allowed store options setting.
     */
    public function storeOptionKeys(): array
    {
        return collect(explode(',', (string) $this->setting('store_option_keys', '')))
            ->map(fn (string $key) => trim($key))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function isBilled(): bool
    {
        return (bool) $this->setting('billed', true);
    }

    public function secretFields(): array
    {
        return ['api_key', 'password'];
    }

    public function isConfigured(): bool
    {
        return $this->endpoint() !== ''
            && ($this->auth()['type'] === 'none' || filled($this->apiKey()));
    }

    public function settingsFields(): array
    {
        return [
            TextInput::make('endpoint')
                ->label(__('Endpoint'))
                ->url()
                ->required()
                ->columnSpanFull()
                ->helperText(__('The API URL, for example https://api.example.com/v1/scrape.')),
            Select::make('method')
                ->label(__('Method'))
                ->options(['GET' => 'GET', 'POST' => 'POST'])
                ->default('GET')
                ->selectablePlaceholder(false),
            Select::make('request_format')
                ->label(__('Request format'))
                ->options([
                    'query' => __('Query params'),
                    'json' => __('JSON body'),
                ])
                ->default('query')
                ->selectablePlaceholder(false),
            TextInput::make('url_param')
                ->label(__('URL param'))
                ->placeholder('url')
                ->helperText(__('The param that holds the product URL.')),
            Select::make('auth_type')
                ->label(__('Authentication'))
                ->options([
                    'none' => __('None'),
                    'query' => __('Key in a query param'),
                    'bearer' => __('Bearer token'),
                    'basic' => __('Basic auth, user and password'),
                    'basic_key' => __('Basic auth, key as user'),
                ])
                ->default('bearer')
                ->selectablePlaceholder(false),
            TextInput::make('auth_param')
                ->label(__('Key param'))
                ->placeholder('api_key')
                ->helperText(__('The query param that holds the key. Only for "Key in a query param".')),
            TextInput::make('api_key')
                ->label(__('API key or user')),
            TextInput::make('password')
                ->label(__('Password'))
                ->helperText(__('Only for "Basic auth, user and password".')),
            Textarea::make('extra_params')
                ->label(__('Extra params'))
                ->rows(3)
                ->columnSpanFull()
                ->helperText(__('One key=value per line, sent with each request. In a JSON body, use dots for nested keys (location.country=de), and valid JSON values (true, 5, ["a"]) are sent as JSON.')),
            Select::make('response_format')
                ->label(__('Response format'))
                ->options([
                    'raw' => __('Raw HTML'),
                    'json' => 'JSON',
                ])
                ->default('raw')
                ->selectablePlaceholder(false),
            TextInput::make('html_path')
                ->label(__('HTML path'))
                ->placeholder('result.content')
                ->helperText(__('The dot path to the HTML in a JSON response.')),
            Toggle::make('html_base64')
                ->label(__('HTML is base64 encoded')),
            Select::make('target_status_type')
                ->label(__('Page status from'))
                ->options([
                    'response' => __('Response status'),
                    'header' => __('Response header'),
                    'json' => __('JSON path'),
                ])
                ->default('response')
                ->selectablePlaceholder(false),
            TextInput::make('target_status_name')
                ->label(__('Page status header or path'))
                ->helperText(__('The header name or the JSON path that holds the status of the product page.')),
            TextInput::make('timeout')
                ->label(__('Timeout (seconds)'))
                ->numeric()
                ->minValue(1),
            Toggle::make('billed')
                ->label(__('Each request costs money'))
                ->default(true)
                ->columnSpanFull()
                ->helperText(__('Turn this off for a free or self-hosted service. For a paid service, only an admin can pick it for a store, and a failed scrape is not retried.')),
            TextInput::make('store_option_keys')
                ->label(__('Allowed store options'))
                ->placeholder('country_code, render_js')
                ->columnSpanFull()
                ->helperText(__('Separate keys with commas. A store can set only these keys in its scraper service settings. Other keys are ignored.')),
        ];
    }
}
