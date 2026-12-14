<?php

namespace App\Enums;

enum ScraperProviderCost: string
{
    case Paid = 'paid';
    case Free = 'free';
    case SelfHosted = 'self_hosted';

    public function label(): string
    {
        return match ($this) {
            self::Paid => __('Paid per request'),
            self::Free => __('Free'),
            self::SelfHosted => __('Self-hosted'),
        };
    }
}
