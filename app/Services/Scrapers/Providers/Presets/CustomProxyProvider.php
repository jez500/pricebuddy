<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\ProxyProvider;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;

/**
 * An HTTP proxy that an admin configures in the settings.
 */
class CustomProxyProvider extends ProxyProvider
{
    public function typeKey(): string
    {
        return 'custom_proxy';
    }

    public function typeLabel(): string
    {
        return __('Custom proxy');
    }

    public function description(): string
    {
        return __('Fetch product pages through an HTTP proxy, for example a residential proxy service.');
    }

    public function summary(): ?string
    {
        return $this->host() !== '' && $this->port() !== '' ? $this->host().':'.$this->port() : null;
    }

    public function settingsFields(): array
    {
        return [
            TextInput::make('host')
                ->label(__('Host'))
                ->required()
                ->placeholder('proxy.example.com')
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    $host = ProxyProvider::normaliseHost((string) $value);

                    if (str_contains($host, '@') || str_contains($host, '/')) {
                        $fail(__('Enter only the host name or IP address, without a user, password or path.'));
                    }
                })
                ->helperText(__('The proxy host name or IP address, without http://.')),
            TextInput::make('port')
                ->label(__('Port'))
                ->required()
                ->integer()
                ->minValue(1)
                ->maxValue(65535),
            TextInput::make('username')
                ->label(__('Username')),
            TextInput::make('password')
                ->label(__('Password')),
            Toggle::make('verify_tls')
                ->label(__('Verify TLS'))
                ->default(true)
                ->columnSpanFull()
                ->helperText(__('Turn this off when the proxy intercepts TLS. Many proxy services do this.')),
        ];
    }
}
