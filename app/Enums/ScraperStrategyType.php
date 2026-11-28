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
            self::SchemaOrg => 'Schema.org metadata',
            self::Selector => 'CSS Selector',
            self::xPath => 'XPath',
            self::Regex => 'Regex',
            self::Json => 'JSON path',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::SchemaOrg => 'Extract embedded data from the page using Schema.org.',
            self::Selector => 'Use CSS selectors to extract a value from a HTML document.',
            self::xPath => 'Use XPath to extract a value from a XML or HTML document.',
            self::Regex => 'Use regular expressions to extract a value from any document.',
            self::Json => 'Use JSON path to extract data from a JSON document.',
        };
    }

    public static function needsValue(?string $type): bool
    {
        return match ($type) {
            self::SchemaOrg->value => false,
            default => true,
        };
    }

    public static function getValueHelp(?string $type): string
    {
        return match ($type) {
            self::SchemaOrg->value => 'Reads the Schema.org product data on the page. No value is needed',
            self::Selector->value => 'CSS selector for the element. Add |attribute_name to read an attribute, for example meta[property=og:price:amount]|content',
            self::xPath->value => 'XPath expression. Use @attribute for an attribute or text() for the text',
            self::Regex->value => 'Regex pattern. Put the value in a capture group ()',
            self::Json->value => 'JSON path to the value, in dot notation, for example offers.price',
            default => ''
        };
    }
}
