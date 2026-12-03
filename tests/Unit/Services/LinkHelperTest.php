<?php

namespace Tests\Unit\Services;

use App\Services\Helpers\LinkHelper;
use Tests\TestCase;

class LinkHelperTest extends TestCase
{
    public function test_it_links_an_http_url(): void
    {
        $this->assertSame(
            '<a href="https://example.com/a?b=1&amp;c=2" title="https://example.com/a?b=1&amp;c=2" target="_blank" rel="noopener noreferrer">https://example.com/a?b=1&amp;c=2</a>',
            LinkHelper::externalLink('https://example.com/a?b=1&c=2')->toHtml(),
        );
    }

    public function test_it_escapes_quotes_and_tags_in_the_url(): void
    {
        $html = LinkHelper::externalLink('https://example.com/"><img src=x onerror=alert(1)>')->toHtml();

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('"><', $html);
        $this->assertStringContainsString('&quot;&gt;&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function test_it_does_not_link_a_javascript_url(): void
    {
        $this->assertSame('javascript:alert(1)', LinkHelper::externalLink('javascript:alert(1)')->toHtml());
    }

    public function test_it_limits_the_link_text(): void
    {
        $html = LinkHelper::externalLink('https://example.com/'.str_repeat('a', 100), 30)->toHtml();

        $this->assertStringContainsString('>https://example.com/aaaaaaaaaa...</a>', $html);
    }
}
