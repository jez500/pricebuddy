<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Where a store's product variants (sizes, colours, screen sizes, ...) are found on a page.
 */
enum VariantSourceType: string implements HasDescription, HasLabel
{
    case SchemaOrg = 'schema_org';

    case Selector = 'selector';

    case Regex = 'regex';

    case Json = 'json';

    case Dom = 'dom';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::SchemaOrg => __('Schema.org metadata'),
            self::Selector => __('JSON in the page (CSS selector)'),
            self::Regex => __('JSON in the page (Regex)'),
            self::Json => __('JSON response'),
            self::Dom => __('Page elements'),
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::SchemaOrg => __('Read variants from Schema.org ProductGroup/hasVariant or a list of offers. No extra configuration needed.'),
            self::Selector => __('Find a JSON blob in the page with a CSS selector, eg script#__NEXT_DATA__ or form.variations_form|data-product_variations.'),
            self::Regex => __('Find a JSON blob in the page with a regex. Enclose the JSON in () to capture it.'),
            self::Json => __('The whole response is JSON, eg a store API.'),
            self::Dom => __('Each variant is an element on the page, eg a size button that is disabled when sold out.'),
        };
    }

    /**
     * Whether this source reads a JSON document (and therefore uses dot paths).
     */
    public function isJson(): bool
    {
        return in_array($this, [self::Selector, self::Regex, self::Json], true);
    }
}
