<?php

namespace App\Filament\Actions\Notifications;

use App\Notifications\Channels\DiscordChannel;
use App\Services\Helpers\PublicUrlHelper;
use Closure;
use Exception;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Http\Client\RequestException;

class TestDiscordAction extends Action
{
    public Closure $settingsCallback;
    protected ?Closure $publicUrlCallback = null;

    public static function getDefaultName(): ?string
    {
        return 'discord_test';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('Test'));

        $this->successNotificationTitle(__('Test notification sent successfully'));

        $this->failureNotificationTitle(__('Error'));

        $this->icon('heroicon-m-bell');

        $this->color('gray');

        $this->action(fn () => $this->testSendingNotification());
    }

    public function setSettings(Closure $settingsCallback): self
    {
        $this->settingsCallback = $settingsCallback;

        return $this;
    }

    public function setPublicUrl(Closure $publicUrlCallback): self
    {
        $this->publicUrlCallback = $publicUrlCallback;

        return $this;
    }

    protected function testSendingNotification(): void
    {
        $settings = call_user_func($this->settingsCallback);
        $publicUrl = $this->publicUrlCallback
            ? call_user_func($this->publicUrlCallback)
            : null;
        $webhookUrl = data_get($settings, 'webhook_url');

        if (empty($webhookUrl)) {
            Notification::make()
                ->title(__('Error'))
                ->body(__('Please save a Discord webhook URL first'))
                ->danger()
                ->send();

            return;
        }

        try {
            $response = DiscordChannel::sendRequest(
                $webhookUrl,
                'Test PriceBuddy notification',
                'This is a test notification from PriceBuddy',
                PublicUrlHelper::to(publicUrl: is_string($publicUrl) ? $publicUrl : null)
            );

            $response->throw();
            $this->success();
        } catch (RequestException|Exception $e) {
            Notification::make()
                ->title(__('Failed to send test notification'))
                ->body(__('Error: :message', ['message' => $e->getMessage()]))
                ->danger()
                ->send();
        }
    }
}
