<?php

namespace App\Services\Scrapers\Providers;

use App\Enums\ScraperProviderCost;
use App\Enums\ScraperProviderKind;

/**
 * What the "Add provider" catalogue shows for a provider type.
 */
final readonly class ProviderMetadata
{
    /**
     * @param  list<string>|null  $sites  Brand names the type reads, null for any site.
     * @param  list<string>  $features  Translated feature labels.
     * @param  string  $monogram  Two capital letters for the logo tile.
     * @param  string  $colour  Hex colour of the logo tile, such as #0F766E.
     */
    public function __construct(
        public ScraperProviderKind $kind,
        public ScraperProviderCost $cost,
        public bool $returnsHtml,
        public ?array $sites,
        public array $features,
        public ?string $docsUrl,
        public ?string $pricingUrl,
        public ?string $signupUrl,
        public string $monogram,
        public string $colour,
    ) {}

    /**
     * Lower-case text the catalogue search matches against.
     */
    public function searchText(string $typeLabel): string
    {
        return mb_strtolower(implode(' ', [$typeLabel, $this->kind->label(), ...$this->features]));
    }
}
