<?php

namespace Tests\Feature\View;

use Tests\TestCase;

class SidebarFooterTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    private function renderFooter(array $overrides = []): string
    {
        return (string) $this->view('components.sidebar-footer', array_merge([
            'content' => 'v1.2.3',
            'failedListingCount' => 0,
            'reviewUrl' => '/admin/products',
            'statusUrl' => '/admin/status',
        ], $overrides));
    }

    public function test_it_shows_the_failed_listing_count_with_a_neutral_review_button(): void
    {
        $html = $this->renderFooter(['failedListingCount' => 3]);

        $this->assertStringContainsString('3 listings failed their last check', $html);
        $this->assertStringContainsString('pb-health--warn', $html);
        $this->assertStringContainsString('pb-btn-neutral', $html);
        $this->assertStringContainsString('href="/admin/products"', $html);
    }

    public function test_it_uses_the_singular_for_one_failed_listing(): void
    {
        $html = $this->renderFooter(['failedListingCount' => 1]);

        $this->assertStringContainsString('1 listing failed its last check', $html);
    }

    public function test_it_shows_a_quiet_ok_state_when_no_listing_failed(): void
    {
        $html = $this->renderFooter();

        $this->assertStringContainsString('All listings checked', $html);
        $this->assertStringNotContainsString('pb-health--warn', $html);
        $this->assertStringNotContainsString('pb-btn-neutral', $html);
    }

    public function test_it_links_to_the_status_page_with_the_version(): void
    {
        $html = $this->renderFooter();

        $this->assertStringContainsString('href="/admin/status"', $html);
        $this->assertStringContainsString('v1.2.3', $html);
    }
}
