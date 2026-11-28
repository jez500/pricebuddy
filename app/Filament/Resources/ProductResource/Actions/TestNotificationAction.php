<?php

namespace App\Filament\Resources\ProductResource\Actions;

use App\Models\Product;
use App\Models\Url;
use App\Notifications\PriceAlertNotification;
use App\Notifications\StockAlertNotification;
use App\Services\Helpers\NotificationsHelper;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Sends a sample alert for the product to the current user through their enabled notification
 * methods, so notification settings can be verified without waiting for a real price change.
 *
 * The "type" argument selects the alert: a price alert (the default) or a back-in-stock alert.
 */
class TestNotificationAction extends Action
{
    public const string TYPE_PRICE = 'price';

    public const string TYPE_STOCK = 'stock';

    /**
     * Test sends allowed for each user in one minute. Test sends use services that an
     * admin set up, such as SMTP or a shared webhook.
     */
    public const int MAX_SENDS_PER_MINUTE = 5;

    public static function getDefaultName(): ?string
    {
        return 'testNotification';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('Test'));

        $this->tooltip(__('Send a sample of this alert to you'));

        $this->link();

        $this->size('sm');

        $this->icon('heroicon-o-paper-airplane');

        $this->action(function (array $arguments): void {
            /** @var Product $product */
            $product = $this->getRecord();
            $user = auth()->user();

            /** @var ?Url $url */
            $url = $product->urls()->first();

            if (! $url) {
                Notification::make()
                    ->title(__('Add a URL to this product to send a test notification'))
                    ->warning()
                    ->send();

                return;
            }

            if (RateLimiter::tooManyAttempts('test-notification:'.$user->getKey(), self::MAX_SENDS_PER_MINUTE)) {
                Notification::make()
                    ->title(__('Too many test notifications'))
                    ->body(__('Wait a minute, then try again.'))
                    ->warning()
                    ->send();

                return;
            }

            RateLimiter::hit('test-notification:'.$user->getKey(), 60);

            $notification = ($arguments['type'] ?? self::TYPE_PRICE) === self::TYPE_STOCK
                ? (new StockAlertNotification($url))->asTest()
                : (new PriceAlertNotification($url))->asTest();

            $results = NotificationsHelper::sendTest($user, $notification);

            if ($results === []) {
                Notification::make()
                    ->title(__('No notification methods to test'))
                    ->body(__('Enable a notification method in your account settings, it must also be configured in the app settings.'))
                    ->warning()
                    ->send();

                return;
            }

            $sent = collect($results)->filter(fn (?string $error) => is_null($error))->keys();
            $failed = collect($results)->filter(fn (?string $error) => ! is_null($error));

            if ($sent->isNotEmpty()) {
                Notification::make()
                    ->title(__('Test notification sent'))
                    ->body(__('Sent via: :methods', ['methods' => $sent->map(fn (string $name) => $this->methodLabel($name))->implode(', ')]))
                    ->success()
                    ->send();
            }

            if ($failed->isNotEmpty()) {
                // Any user can read the db log, so remove URLs, which can hold tokens.
                $failed->each(fn (string $error, string $name) => Log::channel('db')->error(
                    sprintf('Test notification failed for %s: %s', $name, self::redactUrls($error))
                ));

                // Error messages can include service URLs and tokens set by an admin, so only admins see them.
                Notification::make()
                    ->title(__('Test notification failed'))
                    ->body($failed->map(fn (string $error, string $name) => $this->methodLabel($name).': '.
                        ($user->isAdmin() ? $error : __('Ask an administrator to check the settings and logs')))->implode("\n"))
                    ->danger()
                    ->persistent()
                    ->send();
            }
        });
    }

    /**
     * Replace each URL in a message, because a webhook or bot URL holds its token.
     */
    public static function redactUrls(string $message): string
    {
        return (string) preg_replace('~[a-z][a-z0-9+.-]*://\S+~i', '[url removed]', $message);
    }

    protected function methodLabel(string $name): string
    {
        return Str::headline($name);
    }
}
