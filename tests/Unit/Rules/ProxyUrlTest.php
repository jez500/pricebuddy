<?php

namespace Tests\Unit\Rules;

use App\Rules\ProxyUrl;
use Tests\TestCase;

class ProxyUrlTest extends TestCase
{
    /**
     * @return array<int, string>
     */
    protected function runRule(mixed $value, ?ProxyUrl $rule = null): array
    {
        $failures = [];

        ($rule ?? new ProxyUrl)->validate('proxy', $value, function (string $message) use (&$failures): void {
            $failures[] = $message;
        });

        return $failures;
    }

    /**
     * @dataProvider validProxies
     */
    public function test_it_allows_proxy_addresses(string $proxy): void
    {
        $this->assertSame([], $this->runRule($proxy), "Expected {$proxy} to be allowed");
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function validProxies(): array
    {
        return [
            'http with port' => ['http://proxy.example.com:3128'],
            'https with port' => ['https://proxy.example.com:8443'],
            'socks5' => ['socks5://proxy.example.com:1080'],
            'socks5h' => ['socks5h://proxy.example.com:1080'],
            'socks4a' => ['socks4a://proxy.example.com:1080'],
            'bare host and port' => ['proxy.example.com:3128'],
            'bare host' => ['proxy.example.com'],
            'with credentials' => ['http://user:password@proxy.example.com:3128'],
            'bare with credentials' => ['user:password@proxy.example.com:3128'],
            'trailing slash' => ['http://proxy.example.com:3128/'],
            'ipv4 literal' => ['http://127.0.0.1:8080'],
            'private network proxy' => ['http://10.0.0.2:3128'],
            'docker host proxy' => ['http://host.docker.internal:8080'],
            'uppercase scheme' => ['HTTP://proxy.example.com:3128'],
        ];
    }

    /**
     * @dataProvider invalidProxies
     */
    public function test_it_blocks_invalid_proxy_addresses(string $proxy): void
    {
        $this->assertNotEmpty($this->runRule($proxy), "Expected {$proxy} to be blocked");
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function invalidProxies(): array
    {
        return [
            'ftp scheme' => ['ftp://proxy.example.com:21'],
            'gopher scheme' => ['gopher://proxy.example.com:70'],
            'path' => ['http://proxy.example.com:3128/foo'],
            'query' => ['http://proxy.example.com:3128?x=1'],
            'fragment' => ['http://proxy.example.com:3128#x'],
            'whitespace inside' => ['http://proxy.example.com: 3128'],
            'scheme only' => ['http://'],
            'port only host' => ['http://:3128'],
            'port too large' => ['http://proxy.example.com:99999'],
            'port zero' => ['http://proxy.example.com:0'],
            'just a word with spaces' => ['not a proxy'],
        ];
    }

    public function test_an_empty_value_is_valid(): void
    {
        $this->assertSame([], $this->runRule(''));
        $this->assertSame([], $this->runRule(null));
    }

    public function test_a_non_string_value_is_invalid(): void
    {
        $this->assertNotEmpty($this->runRule(3128));
        $this->assertFalse(ProxyUrl::isValid(['http://proxy.example.com:3128']));
    }
}
