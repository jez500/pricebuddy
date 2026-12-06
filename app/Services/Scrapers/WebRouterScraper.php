<?php

namespace App\Services\Scrapers;

use App\Exceptions\UnsafeUrlException;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Jez500\WebScraperForLaravel\AbstractWebScraper;

/**
 * Gets the page HTML through WebRouter (https://github.com/Nimbleway/webrouter), an
 * open-source router over web extract backends. It runs the `webrouter extract`
 * command, which picks a backend that can fetch the page and prints it as JSON.
 * With no API keys WebRouter uses its free keyless backends, so it needs no account.
 *
 * The command runs with a minimal environment: keys that PriceBuddy holds for other
 * features, such as an AI provider, are not passed on. List the variables WebRouter
 * may read in WEBROUTER_PASS_ENV to use your own backend keys.
 *
 * Like the HTTP scraper, PublicUrlGuard checks the URL first, a failed fetch is
 * reported as an error and is not cached, and a 404 or 410 page counts as a page
 * that does not exist rather than a failed fetch.
 */
class WebRouterScraper extends AbstractWebScraper
{
    /**
     * Error statuses whose page is still parsed: a removed product's page is how the
     * soft 404 check marks it discontinued.
     */
    protected const array PARSED_ERROR_STATUSES = [404, 410];

    /**
     * WebRouter reports a 404 or 410 page as a failure without its HTML, with this
     * message. The status is read from it so that such a page still reads as removed.
     */
    protected const string PAGE_STATUS_PATTERN = '/the page came back with status (\d{3})\b/';

    /**
     * Variables the command keeps from the PHP environment, besides those listed in
     * WEBROUTER_PASS_ENV. Every other one is removed.
     */
    protected const array BASE_ENVIRONMENT = [
        'PATH', 'HOME', 'LANG', 'LC_ALL', 'TMPDIR', 'TZ',
        'SSL_CERT_FILE', 'SSL_CERT_DIR',
        'HTTP_PROXY', 'HTTPS_PROXY', 'NO_PROXY', 'http_proxy', 'https_proxy', 'no_proxy',
    ];

    /**
     * Seconds the process may run past the request timeout before it is stopped, for
     * the command to start and print its result.
     */
    protected const int PROCESS_GRACE_SECONDS = 15;

    public function get(): self
    {
        // Check before the cache, so a cached body of a refused URL is not returned.
        try {
            resolve(PublicUrlGuard::class)->assertPublic($this->url);
        } catch (UnsafeUrlException $e) {
            $this->body = '';
            $this->addError(['message' => $e->getMessage(), 'code' => 0]);
            logger()->warning('Refused to scrape URL', ['url' => $e->url, 'reason' => $e->reason]);

            return $this;
        }

        // A null body is not cached, so the next scrape fetches the page again.
        $body = $this->useCache === true
            ? Cache::remember(
                $this->getCacheKey($this->url),
                now()->addMinutes($this->cacheMinsTtl),
                fn () => $this->fetch()
            )
            : $this->fetch();

        $this->body = $body ?? '';

        return $this;
    }

    /**
     * Run `webrouter extract` and return the page HTML, or null after adding an error.
     */
    protected function fetch(): ?string
    {
        try {
            $result = Process::env($this->environment())
                ->timeout($this->getRequestTimeout() + self::PROCESS_GRACE_SECONDS)
                ->run($this->command());
        } catch (Exception $e) {
            $this->addError(['message' => $e->getMessage(), 'code' => $e->getCode()]);
            logger()->error($e->getMessage());

            return null;
        }

        $output = json_decode($result->output(), true);

        if (! $result->successful() || ! is_array($output)) {
            $error = json_decode($result->errorOutput(), true);
            $status = $this->pageStatus((string) data_get($error, 'error.message'));

            // Only the site's own 404 or 410 ("target") means the page is gone. One reached through a
            // redirect is "upstream" and stays a failed fetch, so the product keeps its stock.
            if (data_get($error, 'error.kind') === 'target' && in_array($status, self::PARSED_ERROR_STATUSES, true)) {
                return $this->notFoundPage($status);
            }

            $this->addError([
                'message' => data_get($error, 'error.message')
                    ?: (trim($result->errorOutput()) ?: 'webrouter exited with status '.$result->exitCode()),
                'code' => (int) $result->exitCode(),
            ]);

            return null;
        }

        $document = data_get($output, 'documents.0');
        $status = (int) data_get($document, 'status_code', 200);

        if ($status >= 400 && ! in_array($status, self::PARSED_ERROR_STATUSES, true)) {
            $this->addError(['message' => 'HTTP '.$status.' response', 'code' => $status]);

            return null;
        }

        $content = (string) data_get($document, 'content', '');

        if ($content === '') {
            $this->addError([
                'message' => data_get($output, 'failures.0.error') ?: 'WebRouter returned no content',
                'code' => 0,
            ]);

            return null;
        }

        return $content;
    }

    /**
     * The HTTP status every page in a WebRouter error message came back with, or
     * null when it names none or several (one backend met a 404, another a 403).
     */
    protected function pageStatus(string $message): ?int
    {
        preg_match_all(self::PAGE_STATUS_PATTERN, $message, $matches);
        $statuses = array_unique(array_map('intval', $matches[1]));

        return count($statuses) === 1 ? reset($statuses) : null;
    }

    /**
     * A stand-in for a 404 or 410 page, whose HTML WebRouter does not return. Its
     * title and its 404 page type are what ScrapeUrl's soft 404 check marks as
     * discontinued, whichever title selector the store uses.
     */
    protected function notFoundPage(int $status): string
    {
        $title = 'Page not found (HTTP '.$status.')';

        return '<html><head><title>'.$title.'</title><meta property="og:title" content="'.$title.'"></head>'
            .'<body data-page-type="404"></body></html>';
    }

    /**
     * The command line: the configured command, then the extract arguments.
     *
     * @return array<int, string>
     */
    protected function command(): array
    {
        $command = preg_split('/\s+/', trim((string) config('price_buddy.webrouter.command', 'webrouter')), -1, PREG_SPLIT_NO_EMPTY);

        return [
            ...$command,
            'extract',
            $this->url,
            '--format', 'html',
            '--timeout', (string) $this->getRequestTimeout(),
        ];
    }

    /**
     * The process environment: BASE_ENVIRONMENT keeps its value, the variables named
     * in WEBROUTER_PASS_ENV take the value read in config, and every other variable
     * is removed (a false value removes an inherited variable).
     *
     * @return array<string, string|false>
     */
    protected function environment(): array
    {
        $environment = [];

        foreach (array_merge($_SERVER, $_ENV, getenv()) as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $environment[$name] = in_array($name, self::BASE_ENVIRONMENT, true) ? $value : false;
            }
        }

        return array_merge($environment, (array) config('price_buddy.webrouter.pass_env', []));
    }
}
