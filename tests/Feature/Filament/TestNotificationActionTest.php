<?php

namespace Tests\Feature\Filament;

use App\Enums\NotificationMethods;
use App\Enums\Role;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Actions\TestNotificationAction;
use App\Filament\Resources\ProductResource\Widgets\ProductNotifications;
use App\Models\Product;
use App\Models\User;
use App\Notifications\PriceAlertNotification;
use App\Notifications\StockAlertNotification;
use App\Services\Helpers\NotificationsHelper;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class TestNotificationActionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);

        NotificationsHelper::setSetting(NotificationMethods::Mail, value: ['enabled' => true]);
        NotificationsHelper::setSetting(NotificationMethods::Gotify, value: [
            'enabled' => true,
            'url' => 'https://gotify.test',
            'token' => 'test-token',
        ]);

        $this->user = User::factory()->withNotificationSettings([
            NotificationMethods::Mail->value => ['enabled' => true],
            NotificationMethods::Gotify->value => ['enabled' => false],
        ])->createOne();
        $this->actingAs($this->user);

        $this->product = Product::factory()->addUrlsAndPrices()->create(['user_id' => $this->user->getKey()]);
    }

    public function test_sends_test_price_alert_to_the_users_enabled_methods_only(): void
    {
        Notification::fake();

        Livewire::test(ProductNotifications::class, ['record' => $this->product])
            ->callAction('testNotification', arguments: ['type' => 'price'])
            ->assertHasNoActionErrors()
            ->assertNotified('Test notification sent');

        Notification::assertSentTo(
            $this->user,
            PriceAlertNotification::class,
            fn (PriceAlertNotification $notification, array $channels) => $channels === ['mail']
                && str_starts_with($notification->toArray($this->user)['title'], 'Test: Price ')
        );
    }

    public function test_sends_test_stock_alert(): void
    {
        Notification::fake();

        Livewire::test(ProductNotifications::class, ['record' => $this->product])
            ->callAction('testNotification', arguments: ['type' => 'stock'])
            ->assertNotified('Test notification sent');

        Notification::assertSentTo(
            $this->user,
            StockAlertNotification::class,
            fn (StockAlertNotification $notification) => str_starts_with($notification->toArray($this->user)['title'], 'Test: Back in stock')
        );
    }

    public function test_reports_a_failing_method_and_still_sends_the_others(): void
    {
        Http::fake(['gotify.test/*' => Http::response('nope', 500)]);
        $this->user->update(['settings' => ['notifications' => [
            NotificationMethods::Mail->value => ['enabled' => true],
            NotificationMethods::Gotify->value => ['enabled' => true],
        ]]]);

        $results = NotificationsHelper::sendTest(
            $this->user->fresh(),
            (new PriceAlertNotification($this->product->urls()->first()))->asTest()
        );

        $this->assertSame(['mail', 'gotify'], array_keys($results));
        $this->assertNull($results['mail']);
        $this->assertNotNull($results['gotify']);
    }

    public function test_failure_details_are_only_shown_to_admins(): void
    {
        Http::fake(['gotify.test/*' => Http::response('secret-detail', 500)]);
        $settings = ['notifications' => [NotificationMethods::Gotify->value => ['enabled' => true]]];

        $this->user->update(['role' => Role::User, 'settings' => $settings]);
        Livewire::test(ProductNotifications::class, ['record' => $this->product])
            ->callAction('testNotification', arguments: ['type' => 'price'])
            ->assertNotified(
                FilamentNotification::make()
                    ->title('Test notification failed')
                    ->body('Gotify: Ask an administrator to check the settings and logs')
                    ->danger()
                    ->persistent()
            );

        $this->user->update(['role' => Role::Admin]);
        Livewire::test(ProductNotifications::class, ['record' => $this->product])
            ->callAction('testNotification', arguments: ['type' => 'price'])
            ->assertNotified(
                FilamentNotification::make()
                    ->title('Test notification failed')
                    ->body("Gotify: HTTP request returned status code 500:\nsecret-detail\n")
                    ->danger()
                    ->persistent()
            );
    }

    public function test_warns_when_the_user_has_no_notification_methods_enabled(): void
    {
        Notification::fake();
        $this->user->update(['settings' => ['notifications' => []]]);

        Livewire::test(ProductNotifications::class, ['record' => $this->product])
            ->callAction('testNotification', arguments: ['type' => 'price'])
            ->assertNotified('No notification methods to test');

        Notification::assertNothingSent();
    }

    public function test_warns_when_the_product_has_no_urls(): void
    {
        Notification::fake();
        $product = Product::factory()->create(['user_id' => $this->user->getKey()]);

        Livewire::test(ProductNotifications::class, ['record' => $product])
            ->callAction('testNotification', arguments: ['type' => 'price'])
            ->assertNotified('Add a URL to this product to send a test notification');

        Notification::assertNothingSent();
    }

    public function test_limits_test_sends_per_user(): void
    {
        Notification::fake();

        $page = Livewire::test(ProductNotifications::class, ['record' => $this->product]);

        for ($i = 0; $i < TestNotificationAction::MAX_SENDS_PER_MINUTE; $i++) {
            $page->callAction('testNotification', arguments: ['type' => 'price']);
        }

        $page->callAction('testNotification', arguments: ['type' => 'price'])
            ->assertNotified('Too many test notifications');

        Notification::assertSentToTimes($this->user, PriceAlertNotification::class, TestNotificationAction::MAX_SENDS_PER_MINUTE);
    }

    public function test_reports_a_channel_with_missing_settings_as_failed(): void
    {
        Notification::fake();

        NotificationsHelper::setSetting(NotificationMethods::Discord, value: ['enabled' => true, 'webhook_url' => '']);
        $this->user->update(['settings' => array_merge($this->user->settings ?? [], [
            'notifications' => [
                NotificationMethods::Mail->value => ['enabled' => false],
                NotificationMethods::Discord->value => ['enabled' => true, 'webhook_url' => ''],
            ],
        ])]);
        NotificationsHelper::$userSettings = null;

        Livewire::test(ProductNotifications::class, ['record' => $this->product])
            ->callAction('testNotification', arguments: ['type' => 'price'])
            ->assertNotified('Test notification failed');

        Notification::assertNothingSent();
    }

    public function test_reports_a_user_discord_webhook_on_an_internal_host_as_failed(): void
    {
        Http::preventStrayRequests();

        NotificationsHelper::setSetting(NotificationMethods::Discord, value: ['enabled' => true]);
        $this->user->update(['settings' => array_merge($this->user->settings ?? [], [
            'notifications' => [
                NotificationMethods::Mail->value => ['enabled' => false],
                // Saved before the form checked the host.
                NotificationMethods::Discord->value => ['enabled' => true, 'webhook_url' => 'http://127.0.0.1:9000/hook'],
            ],
        ])]);
        NotificationsHelper::$userSettings = null;

        Livewire::test(ProductNotifications::class, ['record' => $this->product])
            ->callAction('testNotification', arguments: ['type' => 'price'])
            ->assertNotified('Test notification failed');

        Http::assertNothingSent();
        $this->assertSame(
            'The Webhook URL must not point to an internal or reserved host.',
            NotificationsHelper::sendTest($this->user, new PriceAlertNotification($this->product->urls()->first()))['discord'] ?? null
        );
    }

    public function test_lists_the_alerts_set_on_the_product_with_a_test_button(): void
    {
        $this->product->update([
            'notify_price' => 99,
            'notify_percent' => 10,
            'notify_on_change' => false,
            'notify_in_stock' => true,
        ]);

        Livewire::test(ProductNotifications::class, ['record' => $this->product->fresh()])
            ->assertSeeText('Target price')
            ->assertSeeText('10% below the first price')
            ->assertSeeText('Back in stock')
            ->assertDontSeeText('Price change')
            ->assertActionVisible('testNotification');
    }

    public function test_does_not_list_zero_thresholds(): void
    {
        $this->product->update([
            'notify_price' => 0,
            'notify_percent' => 0,
            'notify_on_change' => false,
            'notify_in_stock' => true,
        ]);

        Livewire::test(ProductNotifications::class, ['record' => $this->product->fresh()])
            ->assertDontSeeText('Target price')
            ->assertDontSeeText('Price drop')
            ->assertSeeText('Back in stock');
    }

    public function test_shows_a_target_price_with_all_its_decimals(): void
    {
        $this->product->update([
            'notify_price' => 0.125,
            'notify_percent' => 12.5,
        ]);

        Livewire::test(ProductNotifications::class, ['record' => $this->product->fresh()])
            ->assertSeeText('0.125')
            ->assertSeeText('12.5% below the first price');
    }

    public function test_shows_when_no_alerts_are_set(): void
    {
        $this->product->update([
            'notify_price' => null,
            'notify_percent' => null,
            'notify_on_change' => false,
            'notify_in_stock' => false,
        ]);

        $alertsUrl = e(ProductResource::getUrl('edit', ['record' => $this->product]).'?tab=-alerts-tab');

        // No Edit link. A button opens the Alerts tab instead.
        Livewire::test(ProductNotifications::class, ['record' => $this->product->fresh()])
            ->assertSeeText('No alerts are set for this product.')
            ->assertDontSeeText('Edit')
            ->assertSeeText('Set up alerts')
            ->assertSeeHtml('href="'.$alertsUrl.'"');
    }

    public function test_edit_opens_the_alerts_tab_when_alerts_are_set(): void
    {
        $this->product->update(['notify_price' => 50]);
        $alertsUrl = e(ProductResource::getUrl('edit', ['record' => $this->product]).'?tab=-alerts-tab');

        Livewire::test(ProductNotifications::class, ['record' => $this->product->fresh()])
            ->assertSeeText('Edit')
            ->assertDontSeeText('Set up alerts')
            ->assertSeeHtml('href="'.$alertsUrl.'"');
    }

    public function test_the_product_page_shows_the_notifications_panel(): void
    {
        $this->get(ProductResource::getUrl('view', ['record' => $this->product]))
            ->assertSuccessful()
            ->assertSeeLivewire(ProductNotifications::class);
    }

    public function test_redacts_urls_from_logged_errors(): void
    {
        $message = TestNotificationAction::redactUrls('cURL error 6 for https://discord.com/api/webhooks/123/secret-token');

        $this->assertSame('cURL error 6 for [url removed]', $message);
    }
}
