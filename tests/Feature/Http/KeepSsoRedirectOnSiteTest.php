<?php

namespace Tests\Feature\Http;

use App\Http\Middleware\KeepSsoRedirectOnSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class KeepSsoRedirectOnSiteTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function urls(): array
    {
        return [
            'same host' => ['{app}/admin', true],
            'relative path' => ['/admin/products', true],
            'other host' => ['https://evil.test/phish', false],
            'scheme relative other host' => ['//evil.test/phish', false],
            'javascript' => ['javascript:alert(1)', false],
            'host prefix' => ['{app}.evil.test/', false],
        ];
    }

    #[DataProvider('urls')]
    public function test_it_only_keeps_a_redirect_on_this_site(string $url, bool $kept): void
    {
        $url = str_replace('{app}', rtrim(url('/'), '/'), $url);

        // The SSO plugin routes use the web group, as the home route does.
        $this->withSession([KeepSsoRedirectOnSite::SESSION_KEY => $url])
            ->get('/')
            ->assertRedirect();

        $this->assertSame($kept ? $url : null, session(KeepSsoRedirectOnSite::SESSION_KEY));
    }
}
