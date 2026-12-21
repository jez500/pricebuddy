<?php

namespace App\Services\Helpers;

use App\Enums\NotificationMethods;
use App\Models\User;
use App\Notifications\Channels\DiscordChannel;
use App\Notifications\Channels\NtfyChannel;
use App\Notifications\Channels\TelegramChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Throwable;

class NotificationsHelper
{
    public const string NOTIFICATION_SERVICES_KEY = 'notification_services';

    public static ?array $userSettings = null;

    /**
     * True while sendTest() runs. A channel can then report a failed delivery that
     * it only logs for a normal alert.
     */
    protected static bool $sendingTest = false;

    public static function getServices(): Collection
    {
        return collect(SettingsHelper::getSetting(self::NOTIFICATION_SERVICES_KEY, []))
            ->each(fn ($service, $key) => NotificationMethods::tryFrom($key)
                ? true
                : throw new InvalidArgumentException(
                    sprintf('Invalid notification service: %s', $key)
                ) // Ensure the service is valid.
            )
            ->mapWithKeys(fn ($service, $key) => [
                // Merge the service user settings with app values like channel.
                $key => array_merge(
                    $service,
                    [
                        'channel' => NotificationMethods::tryFrom($key)->getChannel(),
                    ]
                ),
            ]);
    }

    public static function getUserServices(User $user): Collection
    {
        return collect(($user->settings['notifications'] ?? []));
    }

    public static function getEnabled(): Collection
    {
        return self::getServices()
            ->filter(fn ($service, $serviceName) => self::isEnabled($serviceName));
    }

    public static function getUserEnabled(User $user, string|NotificationMethods $service): bool
    {
        $service = self::getServiceName($service);

        return NotificationMethods::tryFrom($service)->requiresUserSettings()
            ? data_get(self::getUserServices($user)->toArray(), $service.'.enabled', false)
            : true;
    }

    public static function isEnabled(string|NotificationMethods $service): bool
    {
        return self::getSetting(self::getServiceName($service), 'enabled', false);
    }

    public static function getEnabledChannels(User $user): Collection
    {
        return self::getEnabled()
            ->filter(fn ($service, $serviceName) => self::getUserEnabled($user, $serviceName))
            ->pluck('channel');
    }

    /**
     * Send a notification through each external channel the user will really receive alerts on.
     *
     * Mirrors the channels used for a real alert (globally enabled and enabled by the user), but
     * skips the in-app database channel. Each channel is sent separately so one failing does not
     * stop the rest.
     *
     * @return array<string, ?string> Service name => error message, null when sent.
     */
    public static function sendTest(User $user, Notification $notification): array
    {
        $results = [];

        foreach (self::getEnabled() as $serviceName => $service) {
            if ($serviceName === NotificationMethods::Database->value || ! self::getUserEnabled($user, $serviceName)) {
                continue;
            }

            // These channels skip a send without an error when a setting is missing, so
            // a test would report them as sent.
            if ($missing = self::missingTestSetting($user, $serviceName)) {
                $results[$serviceName] = $missing;

                continue;
            }

            self::$sendingTest = true;

            try {
                $user->notifyNow($notification, [$service['channel']]);
                $results[$serviceName] = null;
            } catch (Throwable $e) {
                $results[$serviceName] = $e->getMessage();
            } finally {
                self::$sendingTest = false;
            }
        }

        return $results;
    }

    public static function isSendingTest(): bool
    {
        return self::$sendingTest;
    }

    /**
     * The error for a channel that would skip the send because a required setting is
     * missing, or null when the channel can send.
     */
    protected static function missingTestSetting(User $user, string $serviceName): ?string
    {
        return match ($serviceName) {
            NotificationMethods::Discord->value => empty(DiscordChannel::getSettings($user)['webhook_url'] ?? null)
                ? __('No Discord webhook URL is set')
                : DiscordChannel::userWebhookError($user),
            NotificationMethods::Telegram->value => empty(TelegramChannel::getSettings($user)['bot_token'] ?? null)
                || empty(TelegramChannel::getSettings($user)['chat_id'] ?? null)
                ? __('The Telegram bot token or chat ID is not set')
                : null,
            NotificationMethods::Ntfy->value => empty(NtfyChannel::getSettings($user)['topic'] ?? null)
                ? __('No ntfy topic is set')
                : null,
            default => null,
        };
    }

    public static function getSettings(string|NotificationMethods $service): array
    {
        return self::getServices()
            ->get(self::getServiceName($service)) ?? [];
    }

    public static function getSetting(string|NotificationMethods $service, string $name, mixed $default = null): mixed
    {
        return data_get(self::getSettings(self::getServiceName($service)), $name, $default);
    }

    public static function setSetting(string|NotificationMethods $service, string $name = '', mixed $value = null): void
    {
        SettingsHelper::setSetting(
            self::NOTIFICATION_SERVICES_KEY.'.'.self::getServiceName($service).($name ? '.'.$name : ''),
            $value
        );
    }

    public static function getServiceName(string|NotificationMethods $service): string
    {
        return is_string($service) ? $service : $service->value;
    }
}
