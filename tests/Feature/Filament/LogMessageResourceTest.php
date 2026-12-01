<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\LogMessageResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use Yoeriboven\LaravelLogDb\Models\LogMessage;

/**
 * The log table is shared by every user, and some of its context (such as the URL of
 * a product) is typed in by ordinary users. It is shown to admins only, and nothing
 * in it is rendered as HTML.
 */
class LogMessageResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function makeLog(?string $url): LogMessage
    {
        return LogMessage::create([
            'level_name' => 'ERROR',
            'level' => 400,
            'message' => 'Scrape failed',
            'logged_at' => now(),
            'context' => $url === null ? [] : ['url' => $url],
            'extra' => [],
        ]);
    }

    public function test_url_context_is_escaped_in_the_list()
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->makeLog('"><img src=x onerror=alert(1)>');

        $html = Livewire::test(LogMessageResource\Pages\ListLogMessages::class)
            ->assertSuccessful()
            ->html();

        $this->assertStringNotContainsString('<img src=x onerror', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function test_url_context_keeps_its_text_and_title_when_it_is_plain()
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->makeLog('https://example.com/product?id=1&ref=a');

        Livewire::test(LogMessageResource\Pages\ListLogMessages::class)
            ->assertSuccessful()
            ->assertSeeHtml('title="https://example.com/product?id=1&amp;ref=a"')
            ->assertSee('https://example.com/product?id=1&ref=a');
    }

    public function test_a_log_without_a_url_still_lists()
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->makeLog(null);

        Livewire::test(LogMessageResource\Pages\ListLogMessages::class)
            ->assertSuccessful()
            ->assertSee('Scrape failed');
    }

    public function test_admin_can_view_the_log_list_and_a_log()
    {
        $this->actingAs(User::factory()->admin()->create());
        $log = $this->makeLog('https://example.com');

        $this->get(LogMessageResource::getUrl('index'))->assertOk();
        $this->get(LogMessageResource::getUrl('view', ['record' => $log->getKey()]))->assertOk();
    }

    public function test_non_admin_cannot_view_the_log_list_or_a_log()
    {
        $this->actingAs(User::factory()->create());
        $log = $this->makeLog('https://example.com');

        $this->get(LogMessageResource::getUrl('index'))->assertForbidden();
        $this->get(LogMessageResource::getUrl('view', ['record' => $log->getKey()]))->assertForbidden();
    }

    public function test_log_resource_is_only_accessible_to_an_admin()
    {
        $this->actingAs(User::factory()->create());
        $this->assertFalse(LogMessageResource::canViewAny());
        $this->assertFalse(LogMessageResource::canAccess());

        $this->actingAs(User::factory()->admin()->create());
        $this->assertTrue(LogMessageResource::canViewAny());
        $this->assertTrue(LogMessageResource::canAccess());
    }
}
