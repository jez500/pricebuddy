<?php

namespace App\Notifications\Channels;

use App\Enums\NotificationMethods;
use App\Exceptions\UnsafeUrlException;
use App\Models\User;
use App\Notifications\Messages\DiscordProductMessage;
use App\Notifications\Messages\GenericNotificationMessage;
use App\Rules\PublicHttpUrl;
use App\Services\Helpers\NotificationsHelper;
use App\Services\Scrapers\PublicUrlGuard;
use Illuminate\Http\Client\Response;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sends notifications to a Discord channel via an incoming webhook.
 *
 * A webhook url points at a single Discord channel, so it doubles as the
 * routing target. An optional default webhook can be set at the app level and
 * each user may override it with their own (mirrors the Apprise token-override
 * pattern).
 *
 * @see https://discord.com/developers/docs/resources/webhook#execute-webhook
 */
class DiscordChannel
{
    /**
     * Green embed colour used for price-drop alerts.
     */
    public const COLOR_PRICE_DROP = 0x57F287;

    /**
     * @param  User  $notifiable
     */
    public function send($notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toDiscord')) {
            return;
        }

        $message = $notification->toDiscord($notifiable);

        if (! $message instanceof GenericNotificationMessage) {
            return;
        }

        $webhookUrl = self::getSettings($notifiable)['webhook_url'] ?? '';

        if (empty($webhookUrl)) {
            return;
        }

        // Any user can set their own webhook, so it must not point the server at an
        // internal host. Only an admin sets the default, which may be on the admin's
        // own network.
        $isUserWebhook = ! empty($notifiable->getNotificationSettings(NotificationMethods::Discord, 'webhook_url', ''));

        try {
            $response = self::sendRequest(
                $webhookUrl,
                $message->title,
                $message->content,
                $message->url,
                embedDetails: $message instanceof DiscordProductMessage ? $message->toEmbedDetails() : [],
                guarded: $isUserWebhook,
            );
        } catch (UnsafeUrlException $e) {
            // A test checks the webhook first, but DNS can answer differently at send time.
            if (NotificationsHelper::isSendingTest()) {
                throw new RuntimeException(str_replace(':attribute', __('Webhook URL'), PublicHttpUrl::message($e)), previous: $e);
            }

            logger()->warning('Refused to send a Discord notification', [
                'user_id' => $notifiable->getKey(),
                'reason' => $e->reason,
            ]);

            return;
        }

        // A guarded send does not follow redirects, so a redirect means that Discord
        // did not get the message. throw() ignores a 3xx status. A test reports the
        // error. A normal alert logs it, so that the channels after this one still run.
        if ($isUserWebhook && $response->redirect()) {
            if (NotificationsHelper::isSendingTest()) {
                throw new RuntimeException(__('The webhook URL redirected to another address. Use the final webhook URL.'));
            }

            logger()->warning('A Discord webhook answered with a redirect, so the notification was not delivered', [
                'user_id' => $notifiable->getKey(),
                'status' => $response->status(),
            ]);

            return;
        }

        $response->throw();
    }

    /**
     * Why the channel would refuse the user's own webhook, or null when it would send.
     * send() skips a refused webhook without an error, so a test checks this first.
     */
    public static function userWebhookError(User $user): ?string
    {
        $userWebhook = (string) $user->getNotificationSettings(NotificationMethods::Discord, 'webhook_url', '');

        if ($userWebhook === '') {
            return null;
        }

        try {
            resolve(PublicUrlGuard::class)->assertPublic($userWebhook, allowPrivateHosts: false);
        } catch (UnsafeUrlException $e) {
            return str_replace(':attribute', __('Webhook URL'), PublicHttpUrl::message($e));
        }

        return null;
    }

    /**
     * @param  User  $notifiable
     */
    public static function getSettings($notifiable): array
    {
        $settings = NotificationsHelper::getSettings(NotificationMethods::Discord);
        $userWebhook = $notifiable->getNotificationSettings(NotificationMethods::Discord, 'webhook_url', '');
        $settings['webhook_url'] = empty($userWebhook) ? ($settings['webhook_url'] ?? '') : $userWebhook;

        return $settings;
    }

    /**
     * With $guarded, the webhook must be on a public host. The request connects only
     * to the address that the guard checked, and does not follow redirects.
     *
     * @param  array<string, mixed>  $embedDetails
     *
     * @throws UnsafeUrlException When $guarded and the webhook is not on a public host.
     */
    public static function sendRequest(string $webhookUrl, string $title, string $message, string $url = '', int $color = self::COLOR_PRICE_DROP, array $embedDetails = [], bool $guarded = false): Response
    {
        $embed = [
            'title' => Str::limit($title, 256, ''),
            'description' => Str::limit($message, 4096, ''),
            'color' => $color,
        ];

        if ($url !== '') {
            $embed['url'] = $url;
        }

        $request = Http::asJson();

        if ($guarded) {
            $guard = resolve(PublicUrlGuard::class);
            $ips = $guard->assertPublic($webhookUrl, allowPrivateHosts: false);
            $request = $request->withoutRedirecting()->withOptions($guard->pinnedRequestOptions($webhookUrl, $ips));
        }

        return $request->post($webhookUrl, [
            'embeds' => [array_merge($embedDetails, $embed)],
        ]);
    }
}
