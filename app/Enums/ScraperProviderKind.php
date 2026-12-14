<?php

namespace App\Enums;

enum ScraperProviderKind: string
{
    case FetchApi = 'fetch_api';
    case Proxy = 'proxy';
    case ProductData = 'product_data';

    public function label(): string
    {
        return match ($this) {
            self::FetchApi => __('Fetch API'),
            self::Proxy => __('Proxy'),
            self::ProductData => __('Product data'),
        };
    }
}
