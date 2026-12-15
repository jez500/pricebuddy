<?php

namespace Tests\Unit\Services\Scrapers;

use App\Services\Scrapers\Providers\FetchApiProvider;
use App\Services\Scrapers\Providers\FetchApiScraper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Jez500\WebScraperForLaravel\WebScraperInterface;
use Tests\TestCase;

class FetchApiScraperTest extends TestCase
{
    use RefreshDatabase;

    private const string KEY = 'k-secret-123';

    private const string TARGET = 'https://shop.example.com/product?id=5';

    private const string PAGE = '<html><head><title>Widget</title></head><body>$9.99</body></html>';

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeHostResolution(['internal.example.com' => ['10.0.0.5']]);
    }

    /**
     * An inline provider whose declarations come from $config.
     *
     * @param  array<string, mixed>  $config
     */
    private function makeProvider(array $config = []): FetchApiProvider
    {
        return new class($config) extends FetchApiProvider
        {
            /**
             * @param  array<string, mixed>  $config
             */
            public function __construct(private array $config) {}

            public function typeKey(): string
            {
                return 'test_fetch_api';
            }

            public function typeLabel(): string
            {
                return 'Acme';
            }

            public function description(): string
            {
                return 'A fetch API for tests';
            }

            public function endpoint(): string
            {
                return $this->config['endpoint'] ?? 'https://api.test/v1';
            }

            public function method(): string
            {
                return $this->config['method'] ?? parent::method();
            }

            public function requestFormat(): string
            {
                return $this->config['request_format'] ?? parent::requestFormat();
            }

            public function auth(): array
            {
                return $this->config['auth'] ?? parent::auth();
            }

            public function apiKey(): ?string
            {
                return $this->config['api_key'] ?? FetchApiScraperTest::key();
            }

            public function basicPassword(): ?string
            {
                return $this->config['password'] ?? null;
            }

            public function extraParams(): array
            {
                return $this->config['extra_params'] ?? parent::extraParams();
            }

            public function responseFormat(): string
            {
                return $this->config['response_format'] ?? parent::responseFormat();
            }

            public function htmlPath(): ?string
            {
                return $this->config['html_path'] ?? parent::htmlPath();
            }

            public function htmlBase64(): bool
            {
                return $this->config['html_base64'] ?? parent::htmlBase64();
            }

            public function targetStatus(): array
            {
                return $this->config['target_status'] ?? parent::targetStatus();
            }

            public function storeOptionKeys(): array
            {
                return $this->config['store_option_keys'] ?? parent::storeOptionKeys();
            }

            public function secretFields(): array
            {
                return $this->config['secret_fields'] ?? parent::secretFields();
            }

            public function setting(string $name, mixed $default = null): mixed
            {
                return $this->config['settings'][$name] ?? $default;
            }

            public function requestTimeout(): ?int
            {
                return $this->config['timeout'] ?? null;
            }
        };
    }

    public static function key(): string
    {
        return self::KEY;
    }

    /**
     * @param  array<string, string>  $options
     */
    private function scrape(FetchApiProvider $provider, string $url = self::TARGET, array $options = [], bool $cache = false): WebScraperInterface
    {
        return $provider->makeScraper()
            ->from($url)
            ->setUseCache($cache)
            ->setOptions($options)
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function queryOf(Request $request): array
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query;
    }

    private function assertSecretsAbsent(mixed $value): void
    {
        $text = is_string($value) ? $value : (string) json_encode($value);

        $this->assertStringNotContainsString(self::KEY, $text);
        $this->assertStringNotContainsString(rawurlencode(self::KEY), $text);
        $this->assertStringNotContainsString('api_key=', $text);
    }

    /**
     * Record every log message from now on.
     *
     * @return Collection<int, MessageLogged>
     */
    private function captureLogs(): Collection
    {
        $logged = collect();
        Log::listen(fn (MessageLogged $event) => $logged->push($event));

        return $logged;
    }

    /**
     * @param  Collection<int, MessageLogged>  $logged
     */
    private function assertLogsHideTheKey(Collection $logged): void
    {
        foreach ($logged as $event) {
            $this->assertSecretsAbsent([$event->message, $event->context]);
        }
    }

    public function test_get_query_request_with_query_auth(): void
    {
        Http::fake(['*' => Http::response(self::PAGE)]);

        $scraper = $this->scrape($this->makeProvider([
            'auth' => ['type' => 'query', 'param' => 'api_key'],
            'extra_params' => ['render_js' => 'false'],
        ]));

        $this->assertSame(self::PAGE, $scraper->getBody());
        $this->assertSame([], $scraper->getErrors());

        Http::assertSent(function (Request $request) {
            $this->assertSame('GET', $request->method());
            $this->assertStringStartsWith('https://api.test/v1?', $request->url());
            $this->assertEquals(['api_key' => self::KEY, 'url' => self::TARGET, 'render_js' => 'false'], $this->queryOf($request));
            $this->assertFalse($request->hasHeader('Authorization'));

            return true;
        });
    }

    public function test_post_json_request_with_bearer_auth_and_nested_params(): void
    {
        Http::fake(['*' => Http::response(self::PAGE)]);

        $this->scrape($this->makeProvider([
            'method' => 'POST',
            'request_format' => 'json',
            'extra_params' => ['location.country' => 'de'],
        ]));

        Http::assertSent(function (Request $request) {
            $this->assertSame('POST', $request->method());
            $this->assertSame('https://api.test/v1', $request->url());
            $this->assertEquals(['url' => self::TARGET, 'location' => ['country' => 'de']], $request->data());
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer '.self::KEY));

            return true;
        });
    }

    public function test_basic_auth_and_basic_key_auth(): void
    {
        Http::fake(['*' => Http::response(self::PAGE)]);

        $this->scrape($this->makeProvider([
            'auth' => ['type' => 'basic'],
            'api_key' => 'user',
            'password' => 'pass',
        ]));
        $this->scrape($this->makeProvider(['auth' => ['type' => 'basic_key']]));

        $recorded = Http::recorded();

        $this->assertCount(2, $recorded);
        $this->assertTrue($recorded[0][0]->hasHeader('Authorization', 'Basic '.base64_encode('user:pass')));
        $this->assertTrue($recorded[1][0]->hasHeader('Authorization', 'Basic '.base64_encode(self::KEY.':')));
        $this->assertEquals(['url' => self::TARGET], $this->queryOf($recorded[1][0]));
    }

    public function test_html_from_a_json_path(): void
    {
        Http::fake(['*' => Http::response(['result' => ['content' => self::PAGE, 'status_code' => 200]])]);

        $scraper = $this->scrape($this->makeProvider([
            'response_format' => 'json',
            'html_path' => 'result.content',
        ]));

        $this->assertSame(self::PAGE, $scraper->getBody());
        $this->assertSame([], $scraper->getErrors());
    }

    public function test_a_json_response_without_html_is_an_error(): void
    {
        Http::fake(['*' => Http::response(['result' => []])]);

        $scraper = $this->scrape($this->makeProvider([
            'response_format' => 'json',
            'html_path' => 'result.content',
        ]));

        $this->assertSame('', $scraper->getBody());
        $this->assertNotEmpty($scraper->getErrors());
    }

    public function test_base64_html_is_decoded(): void
    {
        Http::fake(['*' => Http::response(['httpResponseBody' => base64_encode(self::PAGE)])]);

        $scraper = $this->scrape($this->makeProvider([
            'response_format' => 'json',
            'html_path' => 'httpResponseBody',
            'html_base64' => true,
        ]));

        $this->assertSame(self::PAGE, $scraper->getBody());
    }

    public function test_target_status_from_a_header_and_from_a_json_path(): void
    {
        $header = $this->makeProvider(['target_status' => ['type' => 'header', 'name' => 'Ant-Page-Status-Code']]);

        Http::fake(['*' => Http::sequence()
            ->push(self::PAGE, 200, ['Ant-Page-Status-Code' => '404'])
            ->push(self::PAGE, 200, ['Ant-Page-Status-Code' => '500'])
            ->push(['result' => ['content' => self::PAGE, 'status_code' => 410]])
            ->push(['result' => ['content' => self::PAGE, 'status_code' => 500]]),
        ]);

        $notFound = $this->scrape($header);
        $this->assertSame(self::PAGE, $notFound->getBody());
        $this->assertSame([], $notFound->getErrors());

        $serverError = $this->scrape($header);
        $this->assertSame('', $serverError->getBody());
        $this->assertSame(500, data_get($serverError->getErrors(), '0.code'));

        $json = $this->makeProvider([
            'response_format' => 'json',
            'html_path' => 'result.content',
            'target_status' => ['type' => 'json', 'name' => 'result.status_code'],
        ]);

        $gone = $this->scrape($json);
        $this->assertSame(self::PAGE, $gone->getBody());
        $this->assertSame([], $gone->getErrors());

        $failed = $this->scrape($json);
        $this->assertSame('', $failed->getBody());
        $this->assertSame(500, data_get($failed->getErrors(), '0.code'));
    }

    public function test_a_target_404_from_the_response_status_keeps_the_html(): void
    {
        Http::fake(['*' => Http::response(self::PAGE, 404)]);

        $scraper = $this->scrape($this->makeProvider());

        $this->assertSame(self::PAGE, $scraper->getBody());
        $this->assertSame([], $scraper->getErrors());
    }

    public function test_api_errors_are_readable_and_hide_the_key(): void
    {
        $logged = $this->captureLogs();
        $provider = $this->makeProvider(['auth' => ['type' => 'query', 'param' => 'api_key']]);

        Http::fake(['*' => Http::sequence()
            ->push(['message' => 'Invalid key '.self::KEY], 401)
            ->push('Too many requests for '.self::KEY, 429),
        ]);

        $unauthorised = $this->scrape($provider);
        $message = data_get($unauthorised->getErrors(), '0.message');

        $this->assertSame('', $unauthorised->getBody());
        $this->assertSame(401, data_get($unauthorised->getErrors(), '0.code'));
        $this->assertStringContainsString('Acme', $message);
        $this->assertStringContainsString('401', $message);
        $this->assertStringContainsString('Invalid key', $message);
        $this->assertSecretsAbsent($unauthorised->getErrors());

        $limited = $this->scrape($provider);
        $message = data_get($limited->getErrors(), '0.message');

        $this->assertStringContainsString('429', $message);
        $this->assertSecretsAbsent($limited->getErrors());

        $this->assertCount(2, $logged->where('level', 'error'));
        $this->assertLogsHideTheKey($logged);
    }

    public function test_connection_timeout_becomes_an_error(): void
    {
        $logged = $this->captureLogs();
        Http::fake(['*' => Http::failedConnection()]);

        $scraper = $this->scrape($this->makeProvider(['auth' => ['type' => 'query', 'param' => 'api_key']]));

        $this->assertSame('', $scraper->getBody());
        $this->assertCount(1, $scraper->getErrors());
        $this->assertStringContainsString('Acme', data_get($scraper->getErrors(), '0.message'));
        $this->assertSecretsAbsent($scraper->getErrors());
        $this->assertCount(1, $logged->where('level', 'error'));
        $this->assertLogsHideTheKey($logged);
    }

    public function test_store_options_are_filtered_by_the_allowlist(): void
    {
        $logged = $this->captureLogs();
        Http::fake(['*' => Http::response(self::PAGE)]);

        $options = ['country_code' => 'de', 'url' => 'http://10.0.0.1/', 'api_key' => 'x'];

        $scraper = $this->scrape($this->makeProvider([
            'auth' => ['type' => 'query', 'param' => 'api_key'],
            'store_option_keys' => ['country_code'],
        ]), options: $options);

        $this->assertSame(['country_code' => 'de'], $scraper->getOptions());

        Http::assertSent(function (Request $request) {
            $this->assertEquals(['country_code' => 'de', 'url' => self::TARGET, 'api_key' => self::KEY], $this->queryOf($request));

            return true;
        });

        $warnings = $logged->where('level', 'warning');

        $this->assertCount(1, $warnings);
        $this->assertSame(['url', 'api_key'], $warnings->first()->context['keys'] ?? null);
        $this->assertStringNotContainsString('10.0.0.1', (string) json_encode($warnings->first()->context));
    }

    public function test_an_allowlisted_store_option_cannot_override_the_url_or_the_key(): void
    {
        Http::fake(['*' => Http::response(self::PAGE)]);

        $this->scrape($this->makeProvider([
            'method' => 'POST',
            'request_format' => 'json',
            'auth' => ['type' => 'query', 'param' => 'api_key'],
            'store_option_keys' => ['url', 'url.host', 'api_key', 'country'],
        ]), options: ['url' => 'http://10.0.0.1/', 'url.host' => '10.0.0.1', 'api_key' => 'x', 'country' => 'de']);

        Http::assertSent(function (Request $request) {
            $this->assertEquals(['country' => 'de', 'url' => self::TARGET], $request->data());
            $this->assertEquals(['api_key' => self::KEY], $this->queryOf($request));

            return true;
        });
    }

    public function test_a_private_target_url_is_refused_before_the_request(): void
    {
        Http::fake(['*' => Http::response(self::PAGE)]);

        $scraper = $this->scrape($this->makeProvider(), 'https://internal.example.com/product');

        Http::assertNothingSent();
        $this->assertSame('', $scraper->getBody());
        $this->assertSame('URL points to an internal or reserved host', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_the_cache_key_has_no_api_key_and_failures_are_not_cached(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push('error', 500)
            ->push(self::PAGE, 200),
        ]);

        $provider = $this->makeProvider(['auth' => ['type' => 'query', 'param' => 'api_key']]);
        $scraper = $provider->makeScraper()->from(self::TARGET);
        $this->assertInstanceOf(FetchApiScraper::class, $scraper);
        $cacheKey = $scraper->requestCacheKey();

        $this->assertStringStartsWith('web_scraper:FetchApiScraper:', $cacheKey);
        $this->assertSecretsAbsent($cacheKey);

        // The key and the password are not part of the cache key.
        $otherKey = $this->makeProvider(['auth' => ['type' => 'query', 'param' => 'api_key'], 'api_key' => 'other', 'password' => 'p']);
        $otherScraper = $otherKey->makeScraper()->from(self::TARGET);
        $this->assertInstanceOf(FetchApiScraper::class, $otherScraper);
        $this->assertSame($cacheKey, $otherScraper->requestCacheKey());

        $failed = $this->scrape($provider, cache: true);
        $this->assertNotEmpty($failed->getErrors());
        $this->assertNull(Cache::get($cacheKey));

        $this->assertSame(self::PAGE, $this->scrape($provider, cache: true)->getBody());
        $this->assertSame(self::PAGE, Cache::get($cacheKey));

        $this->assertSame(self::PAGE, $this->scrape($provider, cache: true)->getBody());
        Http::assertSentCount(2);
    }

    public function test_store_options_change_the_cache_key(): void
    {
        Http::fake(['*' => Http::response(self::PAGE)]);

        $provider = $this->makeProvider(['store_option_keys' => ['country_code']]);

        $this->scrape($provider, options: ['country_code' => 'de'], cache: true);
        $this->scrape($provider, options: ['country_code' => 'us'], cache: true);
        $this->scrape($provider, options: ['country_code' => 'us'], cache: true);

        Http::assertSentCount(2);
        $countries = collect(Http::recorded())->map(fn (array $pair) => $this->queryOf($pair[0])['country_code'] ?? null)->all();
        $this->assertSame(['de', 'us'], $countries);
    }

    public function test_the_endpoint_query_changes_the_cache_key(): void
    {
        $us = $this->makeProvider(['endpoint' => 'https://api.test/v1?country=US'])->makeScraper()->from(self::TARGET);
        $gb = $this->makeProvider(['endpoint' => 'https://api.test/v1?country=GB'])->makeScraper()->from(self::TARGET);
        $this->assertInstanceOf(FetchApiScraper::class, $us);
        $this->assertInstanceOf(FetchApiScraper::class, $gb);

        $this->assertNotSame($us->requestCacheKey(), $gb->requestCacheKey());
    }

    public function test_options_change_the_cache_key_when_the_endpoint_query_is_not_utf8(): void
    {
        $provider = $this->makeProvider(['endpoint' => 'https://api.test/v1?token=%E9', 'store_option_keys' => ['country_code']]);
        $us = $provider->makeScraper()->from(self::TARGET)->setOptions(['country_code' => 'us']);
        $gb = $provider->makeScraper()->from(self::TARGET)->setOptions(['country_code' => 'gb']);
        $this->assertInstanceOf(FetchApiScraper::class, $us);
        $this->assertInstanceOf(FetchApiScraper::class, $gb);

        $this->assertNotSame($us->requestCacheKey(), $gb->requestCacheKey());
    }

    public function test_an_api_redirect_is_an_error_and_is_not_followed(): void
    {
        $options = [];
        Http::fake(function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return str_contains($request->url(), '169.254.169.254')
                ? Http::response('metadata secret')
                : Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/']);
        });

        $scraper = $this->scrape($this->makeProvider(), cache: true);

        Http::assertSentCount(1);
        $this->assertFalse($options['allow_redirects']);
        $this->assertSame('', $scraper->getBody());
        $this->assertSame(302, data_get($scraper->getErrors(), '0.code'));
        $this->assertStringContainsString('302', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_a_failed_api_response_without_the_target_status_is_an_api_error(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push('<html><title>Not found</title></html>', 404)
            ->push(self::PAGE, 200, ['Ant-Page-Status-Code' => '200']),
        ]);

        $provider = $this->makeProvider(['target_status' => ['type' => 'header', 'name' => 'Ant-Page-Status-Code']]);

        $scraper = $this->scrape($provider, cache: true);

        $this->assertSame('', $scraper->getBody());
        $this->assertSame(404, data_get($scraper->getErrors(), '0.code'));
        $this->assertStringContainsString('Acme', data_get($scraper->getErrors(), '0.message'));

        // The error was not cached, so the next scrape asks the API again.
        $this->assertSame(self::PAGE, $this->scrape($provider, cache: true)->getBody());
        Http::assertSentCount(2);
    }

    public function test_basic_auth_header_values_are_hidden_from_errors(): void
    {
        $logged = $this->captureLogs();
        $userPass = base64_encode('user:pass');
        $keyOnly = base64_encode('user:');

        Http::fake(['*' => Http::sequence()
            ->push(['message' => 'Bad credentials: Basic '.$userPass], 401)
            ->push(['detail' => 'Bad credentials: Basic '.$keyOnly], 401),
        ]);

        $basic = $this->scrape($this->makeProvider(['auth' => ['type' => 'basic'], 'api_key' => 'user', 'password' => 'pass']));
        $basicKey = $this->scrape($this->makeProvider(['auth' => ['type' => 'basic_key'], 'api_key' => 'user']));

        foreach ([$basic, $basicKey] as $scraper) {
            $message = data_get($scraper->getErrors(), '0.message');

            $this->assertStringContainsString('Bad credentials', $message);
            $this->assertStringNotContainsString($userPass, $message);
            $this->assertStringNotContainsString($keyOnly, $message);
        }

        $this->assertStringNotContainsString($userPass, (string) json_encode($logged->map(fn (MessageLogged $event) => [$event->message, $event->context])));
    }

    public function test_an_unknown_auth_type_is_an_error_and_sends_nothing(): void
    {
        Http::fake(['*' => Http::response(self::PAGE)]);

        $scraper = $this->scrape($this->makeProvider(['auth' => ['type' => 'digest']]));

        Http::assertNothingSent();
        $this->assertSame('', $scraper->getBody());
        $this->assertStringContainsString('Unknown auth type', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_the_body_is_converted_to_utf8(): void
    {
        Http::fake(['*' => Http::response(
            "<html><head><title>Caf\xE9</title></head></html>",
            200,
            ['Content-Type' => 'text/html; charset=ISO-8859-1'],
        )]);

        $scraper = $this->scrape($this->makeProvider());

        $this->assertStringContainsString('Café', $scraper->getBody());
    }

    public function test_defaults_and_configuration(): void
    {
        $provider = $this->makeProvider();

        $this->assertSame('GET', $provider->method());
        $this->assertSame('query', $provider->requestFormat());
        $this->assertSame('url', $provider->urlParam());
        $this->assertSame(['type' => 'bearer'], $provider->auth());
        $this->assertSame('raw', $provider->responseFormat());
        $this->assertSame(['type' => 'response'], $provider->targetStatus());
        $this->assertSame(['api_key'], $provider->secretFields());
        $this->assertTrue($provider->isConfigured());
        $this->assertCount(1, $provider->settingsFields());
    }

    public function test_every_declared_secret_setting_is_hidden_from_errors(): void
    {
        $provider = $this->makeProvider([
            'secret_fields' => ['api_key', 'tenant_token'],
            'settings' => ['tenant_token' => 'tenant-secret-456'],
            'extra_params' => ['tenant' => 'tenant-secret-456'],
        ]);

        Http::fake(['*' => Http::response(['message' => 'Invalid token tenant-secret-456'], 400)]);

        $errors = $this->scrape($provider)->getErrors();

        $this->assertStringNotContainsString('tenant-secret-456', (string) json_encode($errors));
        $this->assertStringContainsString('Invalid token', (string) data_get($errors, '0.message'));
    }

    public function test_the_provider_timeout_is_the_default_and_a_set_timeout_wins(): void
    {
        $provider = $this->makeProvider(['timeout' => 60]);

        $scraper = $provider->makeScraper();
        $this->assertSame(60, $scraper->getRequestTimeout());
        $this->assertSame(60, $scraper->getRequest()->getOptions()['timeout']);

        $scraper->setRequestTimeout(5);
        $this->assertSame(5, $scraper->getRequest()->getOptions()['timeout']);
    }
}
