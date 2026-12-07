<?php

namespace Tests\Unit\Services;

use App\Enums\ScraperService;
use App\Models\Store;
use App\Services\Scrapers\WebRouterScraper;
use App\Services\ScrapeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Tests\TestCase;

class WebRouterScraperTest extends TestCase
{
    use RefreshDatabase;

    protected const string URL = 'https://shop.example.com/product/1';

    protected const string PAGE = '<html><head><title>Test product</title></head><body><span class="price">$12.34</span></body></html>';

    /**
     * Environment variables the tests set or clear.
     */
    protected const array MANAGED_ENVIRONMENT = ['OPENAI_API_KEY', 'TAVILY_API_KEY', 'WEBROUTER_PASS_ENV', 'UNSET_EXAMPLE_KEY'];

    /**
     * Each managed variable's value in $_SERVER, $_ENV and getenv() before the test.
     *
     * @var array<string, array{server: mixed, env: mixed, getenv: string|false}>
     */
    protected array $originalEnvironment = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::MANAGED_ENVIRONMENT as $name) {
            $this->originalEnvironment[$name] = [
                'server' => $_SERVER[$name] ?? null,
                'env' => $_ENV[$name] ?? null,
                'getenv' => getenv($name),
            ];
            $this->setEnvironment($name, null);
        }

        // Config was loaded before the variables were cleared; tests that need passed variables set them.
        config(['price_buddy.webrouter.pass_env' => []]);
    }

    protected function tearDown(): void
    {
        foreach ($this->originalEnvironment as $name => $original) {
            $this->restore($_SERVER, $name, $original['server']);
            $this->restore($_ENV, $name, $original['env']);
            putenv($original['getenv'] === false ? $name : $name.'='.$original['getenv']);
        }

        parent::tearDown();
    }

    /**
     * Set or clear a variable everywhere Laravel's env() and the scraper read it.
     */
    protected function setEnvironment(string $name, ?string $value): void
    {
        $this->restore($_SERVER, $name, $value);
        $this->restore($_ENV, $name, $value);
        putenv($value === null ? $name : $name.'='.$value);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected function restore(array &$values, string $name, mixed $value): void
    {
        if ($value === null) {
            unset($values[$name]);
        } else {
            $values[$name] = $value;
        }
    }

    protected function pageStatusError(int $status, string $kind = 'target'): string
    {
        return json_encode(['error' => [
            'type' => 'ExtractFailedError',
            'message' => '[nimble] no URL could be extracted: '.self::URL.': the page came back with status '.$status,
            'kind' => $kind,
        ]]);
    }

    protected function extractOutput(string $content = self::PAGE, int $status = 200): string
    {
        return json_encode([
            'provider' => 'jina',
            'documents' => [[
                'url' => self::URL,
                'title' => 'Test product',
                'format' => 'html',
                'status_code' => $status,
                'content' => $content,
            ]],
            'failures' => [],
        ]);
    }

    protected function scrape(bool $useCache = false): WebRouterScraper
    {
        /** @var WebRouterScraper $scraper */
        $scraper = WebScraper::make(ScraperService::WebRouter->value)
            ->from(self::URL)
            ->setUseCache($useCache)
            ->get();

        return $scraper;
    }

    public function test_make_returns_the_webrouter_scraper(): void
    {
        $this->assertInstanceOf(WebRouterScraper::class, WebScraper::make(ScraperService::WebRouter->value));
    }

    public function test_it_returns_the_page_html_from_webrouter_extract(): void
    {
        Process::fake(['*' => Process::result(output: $this->extractOutput())]);

        $scraper = $this->scrape();

        $this->assertSame(self::PAGE, $scraper->getBody());
        $this->assertSame([], $scraper->getErrors());
        $this->assertSame('$12.34', $scraper->getSelector('.price')->first());

        Process::assertRan(fn (PendingProcess $process) => $process->command === [
            'webrouter', 'extract', self::URL, '--format', 'html', '--timeout', '30',
        ] && $process->timeout === 45);
    }

    public function test_the_command_can_have_several_words(): void
    {
        config(['price_buddy.webrouter.command' => 'uvx --from webrouter  webrouter']);
        Process::fake(['*' => Process::result(output: $this->extractOutput())]);

        $this->scrape();

        Process::assertRan(fn (PendingProcess $process) => array_slice($process->command, 0, 5) === [
            'uvx', '--from', 'webrouter', 'webrouter', 'extract',
        ]);
    }

    public function test_the_command_gets_no_keys_unless_they_are_listed(): void
    {
        $this->setEnvironment('OPENAI_API_KEY', 'sk-test-openai');
        $this->setEnvironment('TAVILY_API_KEY', 'tvly-test');
        Process::fake(['*' => Process::result(output: $this->extractOutput())]);

        $this->scrape();

        Process::assertRan(fn (PendingProcess $process) => $process->environment['OPENAI_API_KEY'] === false
            && $process->environment['TAVILY_API_KEY'] === false
            && $process->environment['PATH'] === getenv('PATH'));
    }

    public function test_listed_variables_are_passed_to_the_command(): void
    {
        config(['price_buddy.webrouter.pass_env' => ['TAVILY_API_KEY' => 'tvly-from-config']]);
        $this->setEnvironment('OPENAI_API_KEY', 'sk-test-openai');
        Process::fake(['*' => Process::result(output: $this->extractOutput())]);

        $this->scrape();

        // The value comes from config, so it is still passed when config is cached and .env is not loaded.
        Process::assertRan(fn (PendingProcess $process) => $process->environment['TAVILY_API_KEY'] === 'tvly-from-config'
            && $process->environment['OPENAI_API_KEY'] === false);
    }

    public function test_config_reads_the_values_of_the_listed_variables(): void
    {
        $this->setEnvironment('WEBROUTER_PASS_ENV', ' TAVILY_API_KEY, UNSET_EXAMPLE_KEY ,');
        $this->setEnvironment('TAVILY_API_KEY', 'tvly-test');

        $config = require config_path('price_buddy.php');

        $this->assertSame(['TAVILY_API_KEY' => 'tvly-test'], $config['webrouter']['pass_env']);
    }

    public function test_a_failed_command_is_reported_and_not_cached(): void
    {
        Process::fake(['*' => Process::result(
            errorOutput: json_encode(['error' => ['type' => 'ProviderError', 'message' => 'extract failed']]),
            exitCode: 1,
        )]);

        $scraper = $this->scrape(useCache: true);

        $this->assertSame('', $scraper->getBody());
        $this->assertSame('extract failed', data_get($scraper->getErrors(), '0.message'));
        $this->assertSame(1, data_get($scraper->getErrors(), '0.code'));

        $this->scrape(useCache: true);

        Process::assertRanTimes(fn () => true, 2);
    }

    public function test_a_successful_page_is_cached(): void
    {
        Process::fake(['*' => Process::result(output: $this->extractOutput())]);

        $this->scrape(useCache: true);
        $scraper = $this->scrape(useCache: true);

        $this->assertSame(self::PAGE, $scraper->getBody());
        Process::assertRanTimes(fn () => true, 1);
    }

    public function test_a_missing_command_is_reported(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'sh: webrouter: not found', exitCode: 127)]);

        $scraper = $this->scrape();

        $this->assertSame('sh: webrouter: not found', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_an_error_status_is_reported(): void
    {
        Process::fake(['*' => Process::result(output: $this->extractOutput('<html>Forbidden</html>', 403))]);

        $scraper = $this->scrape();

        $this->assertSame('', $scraper->getBody());
        $this->assertSame('HTTP 403 response', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_a_not_found_page_is_still_parsed(): void
    {
        $page = '<html><title>Product not found</title></html>';
        Process::fake(['*' => Process::result(output: $this->extractOutput($page, 404))]);

        $scraper = $this->scrape();

        $this->assertSame($page, $scraper->getBody());
        $this->assertSame([], $scraper->getErrors());
    }

    public function test_a_not_found_page_reported_as_a_failure_reads_as_removed(): void
    {
        foreach ([404, 410] as $status) {
            Process::fake(['*' => Process::result(errorOutput: $this->pageStatusError($status), exitCode: 1)]);

            $scraper = $this->scrape();

            $this->assertSame([], $scraper->getErrors());
            $this->assertSame('Page not found (HTTP '.$status.')', $scraper->getDom()->filter('title')->text());
        }
    }

    public function test_a_not_found_page_reached_by_a_redirect_is_reported(): void
    {
        Process::fake(['*' => Process::result(errorOutput: $this->pageStatusError(404, 'upstream'), exitCode: 1)]);

        $scraper = $this->scrape(useCache: true);

        $this->assertSame('', $scraper->getBody());
        $this->assertStringEndsWith('the page came back with status 404', data_get($scraper->getErrors(), '0.message'));

        $this->scrape(useCache: true);

        Process::assertRanTimes(fn () => true, 2);
    }

    public function test_mixed_backend_failures_stay_retryable(): void
    {
        // WebRouter gives a mixed failure the kind "upstream"; the statuses are checked as well.
        $parts = [
            '[jina] '.self::URL.': the page came back with status 404',
            '[tavily] '.self::URL.': the page came back with status 403',
            '[firecrawl] '.self::URL.': timed out after 30s',
        ];

        foreach ([$parts, array_reverse($parts)] as $order) {
            foreach (['upstream', 'target'] as $kind) {
                Process::fake(['*' => Process::result(errorOutput: json_encode(['error' => [
                    'type' => 'AllProvidersFailedError',
                    'message' => 'every backend failed: '.implode('; ', $order),
                    'kind' => $kind,
                ]]), exitCode: 1)]);

                $scraper = $this->scrape();

                $this->assertSame('', $scraper->getBody(), $kind);
                $this->assertNotEmpty($scraper->getErrors(), $kind);
            }
        }
    }

    public function test_several_backends_agreeing_on_404_read_as_removed(): void
    {
        Process::fake(['*' => Process::result(errorOutput: json_encode(['error' => [
            'type' => 'AllProvidersFailedError',
            'message' => 'every backend failed: [jina] the page came back with status 404; [nimble] the page came back with status 404',
            'kind' => 'target',
        ]]), exitCode: 1)]);

        $scraper = $this->scrape();

        $this->assertSame([], $scraper->getErrors());
        $this->assertSame('Page not found (HTTP 404)', $scraper->getDom()->filter('title')->text());
    }

    public function test_another_page_status_failure_is_reported(): void
    {
        Process::fake(['*' => Process::result(errorOutput: $this->pageStatusError(403), exitCode: 1)]);

        $scraper = $this->scrape();

        $this->assertSame('', $scraper->getBody());
        $this->assertStringEndsWith('the page came back with status 403', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_an_empty_result_is_reported(): void
    {
        Process::fake(['*' => Process::result(output: json_encode([
            'documents' => [],
            'failures' => [['url' => self::URL, 'error' => 'nothing came back']],
        ]))]);

        $scraper = $this->scrape();

        $this->assertSame('nothing came back', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_a_private_address_is_refused_without_running_the_command(): void
    {
        Process::fake();

        $scraper = WebScraper::make(ScraperService::WebRouter->value)
            ->from('http://192.168.1.10/admin')
            ->setUseCache(false)
            ->get();

        Process::assertNothingRan();
        $this->assertSame('URL points to an internal or reserved host', data_get($scraper->getErrors(), '0.message'));
    }

    public function test_a_store_using_webrouter_scrapes_the_product(): void
    {
        Store::factory()->createOne([
            'domains' => [['domain' => 'shop.example.com']],
            'settings' => [
                'scraper_service' => ScraperService::WebRouter->value,
                'scraper_service_settings' => '',
            ],
        ]);
        $page = '<html><head><meta property="og:title" content="Test product"><meta property="og:price:amount" content="10.00"></head></html>';
        Process::fake(['*' => Process::result(output: $this->extractOutput($page))]);

        $result = ScrapeUrl::new(self::URL)->setMaxAttempts(1)->scrape();

        $this->assertSame('Test product', $result['title']);
        $this->assertSame('10.00', $result['price']);
        Process::assertRan(fn (PendingProcess $process) => in_array(self::URL, $process->command, true));
    }

    public function test_a_removed_product_is_marked_discontinued(): void
    {
        Store::factory()->createOne([
            'domains' => [['domain' => 'shop.example.com']],
            'settings' => [
                'scraper_service' => ScraperService::WebRouter->value,
                'scraper_service_settings' => '',
            ],
        ]);
        Process::fake(['*' => Process::result(errorOutput: $this->pageStatusError(404), exitCode: 1)]);

        $result = ScrapeUrl::new(self::URL)->setMaxAttempts(1)->scrape();

        $this->assertTrue(data_get($result, ScrapeUrl::NOT_FOUND_KEY));
        $this->assertNull(data_get($result, ScrapeUrl::SCRAPE_FAILED_KEY));
    }
}
