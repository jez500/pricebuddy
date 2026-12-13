<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\ProxyProvider;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;

/**
 * An HTTP proxy that an admin configures in the settings.
 */
class CustomProxyProvider extends ProxyProvider
{
    public function key(): string
    {
        return 'custom_proxy';
    }

    public function label(): string
    {
        return __('Custom proxy');
    }

    public function description(): string
    {
        return __('Fetch product pages through an HTTP proxy, for example a residential proxy service.');
    }

    public function settingsFields(): array
    {
        return [
            TextInput::make('host')
                ->label(__('Host'))
                ->required()
                ->placeholder('proxy.example.com')
                ->helperText(__('The proxy host name or IP address, without http://.')),
            TextInput::make('port')
                ->label(__('Port'))
                ->required()
                ->numeric()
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
