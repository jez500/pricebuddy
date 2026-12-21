<?php

namespace Tests\Unit\Notifications\Channels;

use App\Enums\NotificationMethods;
use App\Events\PriceCreatedEvent;
use App\Listeners\PriceCreatedListener;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Channels\DiscordChannel;
use App\Notifications\PriceAlertNotification;
use App\Notifications\StockAlertNotification;
use App\Rules\PublicHttpUrl;
use App\Services\Helpers\NotificationsHelper;
use App\Services\Scrapers\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class DiscordChannelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_user_webhook_overrides_default()
    {
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: [
            'enabled' => true,
            'webhook_url' => 'https://discord.com/api/webhooks/default',
        ]);

        // Falls back to the app-level default when the user has none.
        $user = User::factory()->withNotificationSettings([
            NotificationMethods::Discord->value => ['enabled' => true],
        ])->createOne();
        $this->assertEquals(
            'https://discord.com/api/webhooks/default',
            DiscordChannel::getSettings($user)['webhook_url']
        );

        // The user's own webhook takes precedence.
        $userWithOverride = User::factory()->withNotificationSettings([
            NotificationMethods::Discord->value => [
                'enabled' => true,
                'webhook_url' => 'https://discord.com/api/webhooks/mine',
            ],
        ])->createOne();
        $this->assertEquals(
            'https://discord.com/api/webhooks/mine',
            DiscordChannel::getSettings($userWithOverride)['webhook_url']
        );
    }

    public function test_send_notification_posts_embed()
    {
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: [
            'enabled' => true,
            'webhook_url' => 'https://discord.com/api/webhooks/default',
        ]);

        $user = User::factory()->withNotificationSettings([
            NotificationMethods::Discord->value => [
                'enabled' => true,
                'webhook_url' => 'https://discord.com/api/webhooks/mine',
            ],
        ])->createOne();

        $product = Product::factory()->addUrlsAndPrices()->create([
            'title' => 'Notif product',
            'image' => 'https://example.com/product.jpg',
        ]);

        $notification = new PriceAlertNotification($product->urls()->first());
        $message = $notification->toDiscord($user);

        Http::fake([
            'discord.com/api/webhooks/mine' => Http::response(),
        ]);

        (new DiscordChannel)->send($user, $notification);

        Http::assertSent(function (Request $request) use ($message) {
            $embed = $request['embeds'][0] ?? [];

            return $request->url() === 'https://discord.com/api/webhooks/mine' &&
                $request->method() === 'POST' &&
                $embed['title'] === $message->title &&
                $embed['description'] === $message->content &&
                $embed['url'] === $message->url &&
                $embed['color'] === DiscordChannel::COLOR_PRICE_DROP &&
                $embed['thumbnail']['url'] === 'https://example.com/product.jpg' &&
                in_array('Current price', array_column($embed['fields'], 'name')) &&
                $embed['footer']['text'] === 'PriceBuddy';
        });
    }

    public function test_simple_connection_test_remains_supported_and_limits_long_text(): void
    {
        Http::fake(['discord.com/*' => Http::response()]);

        DiscordChannel::sendRequest(
            'https://discord.com/api/webhooks/test',
            str_repeat('A', 300),
            str_repeat('B', 4500),
        );

        Http::assertSent(function (Request $request) {
            $embed = $request['embeds'][0];

            return strlen($embed['title']) === 256 &&
                strlen($embed['description']) === 4096 &&
                ! isset($embed['thumbnail']) &&
                ! isset($embed['fields']);
        });
    }

    public function test_stock_notification_posts_last_recorded_price_and_thumbnail(): void
    {
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: [
            'enabled' => true,
            'webhook_url' => 'https://discord.com/api/webhooks/default',
        ]);
        $user = User::factory()->create();
        $product = Product::factory()->addUrlsAndPrices(urlCount: 1, priceCount: 1)->create([
            'title' => 'Product back in stock',
            'image' => 'https://example.com/product.jpg',
        ]);
        Http::fake(['discord.com/*' => Http::response()]);

        (new DiscordChannel)->send($user, new StockAlertNotification($product->urls()->first()));

        Http::assertSent(function (Request $request) {
            $embed = $request['embeds'][0];
            $fields = array_column($embed['fields'], 'value', 'name');

            return $embed['title'] === 'Back in stock' &&
                $embed['description'] === 'Product back in stock' &&
                $embed['thumbnail']['url'] === 'https://example.com/product.jpg' &&
                isset($fields['Last recorded price'], $fields['Price recorded']) &&
                ! isset($fields['Current price']);
        });
    }

    public function test_no_request_without_webhook()
    {
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: [
            'enabled' => true,
        ]);

        $user = User::factory()->withNotificationSettings([
            NotificationMethods::Discord->value => ['enabled' => true],
        ])->createOne();

        $product = Product::factory()->addUrlsAndPrices()->create();
        $notification = new PriceAlertNotification($product->urls()->first());

        (new DiscordChannel)->send($user, $notification);

        Http::assertNothingSent();
    }

    /**
     * Any user can set their own webhook, so the server must not POST to an
     * internal host for them (GHSA-43hx-r569-4f24 and its duplicates).
     */
    public function test_a_user_webhook_on_an_internal_host_is_refused(): void
    {
        $this->fakeHostResolution(['internal.example.com' => ['10.0.0.5']]);
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: ['enabled' => true]);
        $product = Product::factory()->addUrlsAndPrices()->create();
        $notification = new PriceAlertNotification($product->urls()->first());

        foreach (['http://127.0.0.1:8080/hook', 'http://169.254.169.254/latest', 'http://internal.example.com/hook', 'http://[0:0:0:0:0:ffff:7f00:1]/hook'] as $webhook) {
            $user = User::factory()->withNotificationSettings([
                NotificationMethods::Discord->value => ['enabled' => true, 'webhook_url' => $webhook],
            ])->createOne();

            (new DiscordChannel)->send($user, $notification);
        }

        Http::assertNothingSent();
    }

    public function test_a_user_webhook_is_pinned_and_does_not_follow_redirects(): void
    {
        $this->fakeHostResolution(['discord.com' => ['162.159.137.232']]);
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: ['enabled' => true]);
        $user = User::factory()->withNotificationSettings([
            NotificationMethods::Discord->value => ['enabled' => true, 'webhook_url' => 'https://discord.com/api/webhooks/mine'],
        ])->createOne();
        $product = Product::factory()->addUrlsAndPrices()->create();
        $options = [];

        Http::fake(function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response();
        });

        (new DiscordChannel)->send($user, new PriceAlertNotification($product->urls()->first()));

        Http::assertSentCount(1);
        $this->assertFalse($options['allow_redirects'] ?? true);
        $this->assertSame(['discord.com:443:162.159.137.232'], $options['curl'][CURLOPT_RESOLVE] ?? null);
    }

    /**
     * The channel does not follow a redirect from a user webhook, so the message
     * is not delivered. A test notification must report that as a failure.
     */
    public function test_a_redirect_from_a_user_webhook_is_a_failed_send(): void
    {
        $this->fakeHostResolution(['discord.com' => ['162.159.137.232']]);
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: ['enabled' => true]);
        $user = User::factory()->withNotificationSettings([
            NotificationMethods::Discord->value => ['enabled' => true, 'webhook_url' => 'https://discord.com/api/webhooks/mine'],
        ])->createOne();
        $product = Product::factory()->addUrlsAndPrices()->create();

        Http::fake(['discord.com/*' => Http::response('', 307, ['Location' => 'http://127.0.0.1/hook'])]);

        $results = NotificationsHelper::sendTest($user, new PriceAlertNotification($product->urls()->first()));

        Http::assertSentCount(1);
        $this->assertSame(
            __('The webhook URL redirected to another address. Use the final webhook URL.'),
            $results[NotificationMethods::Discord->value] ?? null,
        );
    }

    /**
     * A normal alert logs a redirect and goes on, so the channels after Discord,
     * such as the database channel, still get the alert.
     */
    public function test_a_redirect_from_a_user_webhook_does_not_stop_a_normal_alert(): void
    {
        $this->fakeHostResolution(['discord.com' => ['162.159.137.232']]);
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: ['enabled' => true]);
        $user = User::factory()->withNotificationSettings([
            NotificationMethods::Discord->value => ['enabled' => true, 'webhook_url' => 'https://discord.com/api/webhooks/mine'],
        ])->createOne();
        $product = Product::factory()->addUrlsAndPrices()->create();

        Http::fake(['discord.com/*' => Http::response('', 307, ['Location' => 'http://127.0.0.1/hook'])]);

        $user->notifyNow(new PriceAlertNotification($product->urls()->first()));

        Http::assertSentCount(1);
        $this->assertSame(1, $user->notifications()->count());
    }

    /**
     * A price alert from the listener still reaches the database channel and is
     * marked as notified when the user webhook answers with a redirect.
     */
    public function test_the_price_listener_marks_a_price_notified_after_a_webhook_redirect(): void
    {
        $this->fakeHostResolution(['discord.com' => ['162.159.137.232']]);
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: ['enabled' => true]);
        $user = User::factory()->withNotificationSettings([
            NotificationMethods::Discord->value => ['enabled' => true, 'webhook_url' => 'https://discord.com/api/webhooks/mine'],
        ])->createOne();
        $product = Event::fakeFor(fn () => Product::factory()->addUrlsAndPrices()->createOne(['user_id' => $user->getKey()]), [PriceCreatedEvent::class]);
        $product->update(['notify_price' => 100000]);
        $price = $product->urls()->first()->prices()->latest('id')->firstOrFail();
        $price->update(['notified' => false]);

        Http::fake(['discord.com/*' => Http::response('', 307, ['Location' => 'http://127.0.0.1/hook'])]);

        (new PriceCreatedListener)->handle(new PriceCreatedEvent($price));

        Http::assertSentCount(1);
        $this->assertTrue($price->fresh()->notified);
        $this->assertSame(1, $user->notifications()->count());
    }

    /**
     * The test checks the webhook before it sends. If DNS answers differently at
     * send time, the channel refuses the webhook, and the test must report that.
     */
    public function test_a_send_time_refusal_is_reported_by_a_test_notification(): void
    {
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            protected int $calls = 0;

            public function resolve(string $host): array
            {
                return ++$this->calls === 1 ? ['162.159.137.232'] : ['10.0.0.5'];
            }
        });
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: ['enabled' => true]);
        $user = User::factory()->withNotificationSettings([
            NotificationMethods::Discord->value => ['enabled' => true, 'webhook_url' => 'https://discord.com/api/webhooks/mine'],
        ])->createOne();
        $product = Product::factory()->addUrlsAndPrices()->create();

        $results = NotificationsHelper::sendTest($user, new PriceAlertNotification($product->urls()->first()));

        Http::assertNothingSent();
        $this->assertSame(
            str_replace(':attribute', __('Webhook URL'), __('The :attribute must not point to an internal or reserved host.')),
            $results[NotificationMethods::Discord->value] ?? null,
        );
    }

    /**
     * SCRAPER_ALLOW_PRIVATE_HOSTS is for scraping. It must not let a user point
     * their webhook at an internal host.
     */
    public function test_the_private_scrape_hosts_setting_does_not_allow_an_internal_user_webhook(): void
    {
        config()->set('price_buddy.allow_private_scrape_hosts', true);
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: ['enabled' => true]);
        $user = User::factory()->withNotificationSettings([
            NotificationMethods::Discord->value => ['enabled' => true, 'webhook_url' => 'http://127.0.0.1:8080/hook'],
        ])->createOne();
        $product = Product::factory()->addUrlsAndPrices()->create();

        (new DiscordChannel)->send($user, new PriceAlertNotification($product->urls()->first()));

        Http::assertNothingSent();
        $this->assertNotNull(DiscordChannel::userWebhookError($user));
        $this->assertTrue(Validator::make(['url' => 'http://127.0.0.1:8080/hook'], ['url' => new PublicHttpUrl(allowPrivateHosts: false)])->fails());
        $this->assertTrue(Validator::make(['url' => 'http://127.0.0.1:8080/hook'], ['url' => new PublicHttpUrl])->passes());
    }

    /**
     * Only an admin can set the default webhook, so it may point at a relay on the
     * admin's own network.
     */
    public function test_the_admin_default_webhook_may_use_an_internal_host(): void
    {
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: [
            'enabled' => true,
            'webhook_url' => 'http://192.168.1.20:8080/hook',
        ]);
        $user = User::factory()->withNotificationSettings([
            NotificationMethods::Discord->value => ['enabled' => true],
        ])->createOne();
        $product = Product::factory()->addUrlsAndPrices()->create();

        Http::fake(['192.168.1.20:8080/*' => Http::response()]);

        (new DiscordChannel)->send($user, new PriceAlertNotification($product->urls()->first()));

        Http::assertSentCount(1);
    }

    public function test_disable_service()
    {
        NotificationsHelper::setSetting(NotificationMethods::Discord, value: [
            'enabled' => true,
            'webhook_url' => 'https://discord.com/api/webhooks/default',
        ]);

        $user = User::factory()->withNotificationSettings([
            NotificationMethods::Discord->value => ['enabled' => true],
        ])->createOne();
        $this->assertTrue(
            in_array(NotificationMethods::Discord->getChannel(), NotificationsHelper::getEnabledChannels($user)->all())
        );

        NotificationsHelper::setSetting(NotificationMethods::Discord, value: [
            'enabled' => false,
            'webhook_url' => 'https://discord.com/api/webhooks/default',
        ]);
        $this->assertFalse(
            in_array(NotificationMethods::Discord->getChannel(), NotificationsHelper::getEnabledChannels($user)->all())
        );
    }
}
