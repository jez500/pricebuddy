<?php

namespace Tests\Unit\Services\Scrapers;

use App\Exceptions\UnsafeUrlException;
use App\Services\Scrapers\PublicUrlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SCRAPER_ALLOWED_PRIVATE_HOSTS lets the scrapers reach a few named private
 * hosts, while every other private host stays blocked.
 */
class PublicUrlGuardAllowedHostsTest extends TestCase
{
    protected function guard(): PublicUrlGuard
    {
        return resolve(PublicUrlGuard::class);
    }

    public static function allowedUrls(): array
    {
        return [
            'host and port' => [['192.168.1.20:5005'], 'http://192.168.1.20:5005/get-product'],
            'host on any port' => [['aliexpress-api'], 'http://aliexpress-api:8000/get-product'],
            'case and spaces' => [[' AliExpress-API:5005 '], 'http://aliexpress-api:5005/'],
            'default port' => [['proxy.lan:80'], 'http://proxy.lan/page'],
        ];
    }

    #[DataProvider('allowedUrls')]
    public function test_a_listed_private_host_is_allowed(array $allowed, string $url): void
    {
        $this->fakeHostResolution(default: ['10.0.0.8']);
        config()->set('price_buddy.allowed_private_scrape_hosts', $allowed);

        $this->assertSame([], $this->guard()->assertPublic($url));
    }

    public static function blockedUrls(): array
    {
        return [
            'other port' => [['192.168.1.20:5005'], 'http://192.168.1.20:22/'],
            'other host' => [['192.168.1.20:5005'], 'http://192.168.1.21:5005/'],
            'empty list' => [[], 'http://192.168.1.20:5005/'],
            'metadata address' => [['192.168.1.20'], 'http://169.254.169.254/latest/meta-data/'],
        ];
    }

    #[DataProvider('blockedUrls')]
    public function test_other_private_hosts_stay_blocked(array $allowed, string $url): void
    {
        config()->set('price_buddy.allowed_private_scrape_hosts', $allowed);

        $this->expectException(UnsafeUrlException::class);

        $this->guard()->assertPublic($url);
    }

    public function test_a_non_http_scheme_is_refused_even_for_a_listed_host(): void
    {
        config()->set('price_buddy.allowed_private_scrape_hosts', ['192.168.1.20']);

        $this->expectException(UnsafeUrlException::class);

        $this->guard()->assertPublic('file://192.168.1.20/etc/passwd');
    }

    public function test_a_listed_host_is_refused_when_the_caller_does_not_check_redirects(): void
    {
        config()->set('price_buddy.allowed_private_scrape_hosts', ['192.168.1.20:5005']);

        $this->expectException(UnsafeUrlException::class);

        $this->guard()->assertPublic('http://192.168.1.20:5005/get-product?url=x', allowListedHosts: false);
    }

    public function test_the_list_is_read_from_a_comma_separated_env_value(): void
    {
        $this->assertSame(['a:1', 'b'], PublicUrlGuard::parseHostList(' a:1, ,b ,'));
        $this->assertSame([], PublicUrlGuard::parseHostList(null));
    }
}
