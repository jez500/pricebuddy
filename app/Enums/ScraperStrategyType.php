<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum ScraperStrategyType: string implements HasDescription, HasLabel
{
    case SchemaOrg = 'schema_org';

    case Selector = 'selector';

    case xPath = 'xpath';

    case Regex = 'regex';

    case Json = 'json';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::SchemaOrg => __('Schema.org metadata'),
            self::Selector => __('CSS Selector'),
            self::xPath => __('XPath'),
            self::Regex => __('Regex'),
            self::Json => __('JSON path'),
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::SchemaOrg => __('Extract embedded data from the page using Schema.org.'),
            self::Selector => __('Use CSS selectors to extract a value from a HTML document.'),
            self::xPath => __('Use XPath to extract a value from a XML or HTML document.'),
            self::Regex => __('Use regular expressions to extract a value from any document.'),
            self::Json => __('Use JSON path to extract data from a JSON document.'),
        };
    }

    /**
     * Filament 4 gives an enum field state as the enum case, not its value.
     */
    public static function needsValue(self|string|null $type): bool
    {
        return match ($type instanceof self ? $type->value : $type) {
            self::SchemaOrg->value => false,
            default => true,
        };
    }

    public static function getValueHelp(self|string|null $type): string
    {
        return match ($type instanceof self ? $type->value : $type) {
            self::SchemaOrg->value => __('Reads the Schema.org product data on the page. No value is needed'),
            self::Selector->value => __('CSS selector for the element. Add |attribute_name to read an attribute, for example meta[property=og:price:amount]|content'),
            self::xPath->value => __('XPath expression. Use @attribute for an attribute or text() for the text'),
            self::Regex->value => __('Regex pattern. Put the value in a capture group ()'),
            self::Json->value => __('JSON path to the value, in dot notation, for example offers.price'),
            default => ''
        };
    }
}
