<?php

namespace Tests\Feature\View;

use Tests\TestCase;

/**
 * The sidebar footer shows only the version, linked to the status page.
 */
class SidebarFooterTest extends TestCase
{
    public function test_it_links_the_version_to_the_status_page(): void
    {
        $html = (string) $this->view('components.sidebar-footer', ['content' => 'v1.2.3']);

        $this->assertStringContainsString('href="/admin/status"', $html);
        $this->assertStringContainsString('v1.2.3', $html);
        $this->assertStringNotContainsString('pb-health', $html);
    }
}
