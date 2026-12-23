<?php

namespace Tests\Unit\Notifications;

use App\Models\Product;
use App\Models\Store;
use App\Models\Url;
use App\Models\User;
use App\Notifications\Messages\GenericNotificationMessage;
use App\Notifications\StockAlertNotification;
use App\Settings\AppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL as URLFacade;
use Tests\TestCase;

class StockAlertNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_to_gotify_formats_message_correctly()
    {
        [$user, $url] = $this->createStoreProductAndUrl('Test Store', 'Test Product');

        $message = (new StockAlertNotification($url))->toGotify($user);

        $this->assertInstanceOf(GenericNotificationMessage::class, $message);
        $this->assertEquals('Back in stock: Test Product', $message->title);
        $this->assertStringContainsString('Test Store has Test Product back in stock', $message->content);
        $this->assertEquals(5, $message->priority);
    }

    public function test_telegram_ntfy_apprise_share_generic_message()
    {
        [$user, $url] = $this->createStoreProductAndUrl('Test Store', 'Test Product');

        $notification = new StockAlertNotification($url);

        foreach (['toTelegram', 'toNtfy', 'toApprise'] as $method) {
            $message = $notification->{$method}($user);
            $this->assertInstanceOf(GenericNotificationMessage::class, $message);
            $this->assertEquals('Back in stock: Test Product', $message->title);
        }
    }

    public function test_database_array_contains_product_details()
    {
        [$user, $url] = $this->createStoreProductAndUrl('Test Store', 'Test Product');

        $data = (new StockAlertNotification($url))->toArray($user);

        $this->assertEquals('Back in stock: Test Product', $data['title']);
        $this->assertEquals('Test Product', $data['productName']);
        $this->assertEquals('Test Store', $data['storeName']);
    }

    /**
     * An email client cannot open a relative link or load a relative image.
     */
    public function test_email_links_and_image_are_absolute_urls()
    {
        [$user, $url] = $this->createStoreProductAndUrl('Test Store', 'Test Product');
        $url->product->update(['image' => '/proxy.php?u=https://cdn.example.com/a.png']);

        URLFacade::forceRootUrl('https://request-host.example.test');

        try {
            $notification = new StockAlertNotification($url->fresh());
            $data = $notification->toArray($user);
            $appUrl = rtrim((string) config('app.url'), '/');
            $productUrl = $appUrl.'/'.ltrim($url->product->view_url, '/');

            $this->assertSame($productUrl, $data['productUrl']);
            $this->assertSame(url('/proxy.php?u=https://cdn.example.com/a.png'), $data['imgUrl']);

            $html = (string) $notification->toMail($user)->render();
            $this->assertStringContainsString('href="'.$productUrl.'"', $html);
            $this->assertStringNotContainsString('href="'.$url->product->view_url.'"', $html);
            $this->assertSame(2, substr_count($html, 'href="'.$appUrl.'"'));
        } finally {
            URLFacade::forceRootUrl(null);
        }
    }

    /**
     * The in-app notification keeps a path, so the link stays on the current host.
     */
    public function test_database_notification_view_link_is_a_path()
    {
        [$user, $url] = $this->createStoreProductAndUrl('Test Store', 'Test Product');

        $data = (new StockAlertNotification($url))->toDatabase($user);

        $this->assertSame($url->product->view_url, data_get($data, 'actions.0.url'));
    }

    public function test_email_product_link_uses_configured_public_url(): void
    {
        [$user, $url] = $this->createStoreProductAndUrl('Test Store', 'Test Product');

        $settings = AppSettings::new();
        $settings->public_url = 'https://pricebuddy.example.com/pricebuddy/';
        $settings->save();

        $notification = new StockAlertNotification($url);

        $this->assertSame(
            'https://pricebuddy.example.com/pricebuddy'.$url->product->view_url,
            $notification->toArray($user)['productUrl']
        );

        $html = (string) $notification->toMail($user)->render();
        $this->assertSame(2, substr_count($html, 'href="https://pricebuddy.example.com/pricebuddy"'));
    }

    /**
     * @return array{0: User, 1: Url}
     */
    protected function createStoreProductAndUrl(string $storeName, string $productTitle): array
    {
        $user = User::factory()->create();

        $store = Store::factory()->create([
            'name' => $storeName,
            'settings' => [
                'locale_settings' => [
                    'locale' => 'en_US',
                    'currency' => 'USD',
                ],
            ],
        ]);

        $product = Product::factory()->create(['title' => $productTitle, 'user_id' => $user->getKey()]);
        $url = Url::factory()->for($store)->for($product)->create([
            'url' => 'https://example.com/product',
        ]);

        return [$user, $url];
    }
}
