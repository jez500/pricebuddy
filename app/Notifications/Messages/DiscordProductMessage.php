<?php

namespace App\Notifications\Messages;

use App\Models\Price;
use App\Models\Url;
use App\Services\Helpers\CurrencyHelper;
use App\Settings\AppSettings;
use Illuminate\Support\Str;

/**
 * Product context for Discord embeds, without changing other delivery channels.
 */
class DiscordProductMessage extends GenericNotificationMessage
{
    public ?string $thumbnailUrl = null;

    public string $historyUrl = '';

    /** @var array<int, array{name: string, value: string, inline: bool}> */
    public array $fields = [];

    /**
     * Compare the triggering price (or the latest) with the one before it, using its store's currency.
     */
    public static function forPriceAlert(Url $url, ?Price $current = null): self
    {
        $message = self::forProduct($url, __('Price alert'));
        if ($current) {
            $previous = $url->previousPrice($current);
        } else {
            $latest = $url->prices()->reorder()->orderByDesc('created_at')->orderByDesc('id')->limit(2)->get();
            /** @var Price|null $current */
            $current = $latest->first();
            /** @var Price|null $previous */
            $previous = $latest->get(1);
        }

        if ($current) {
            $message->field(__('Current price'), self::formatPrice($url, (float) $current->price));
        }

        if ($current && $previous) {
            $message->field(__('Previous price'), self::formatPrice($url, (float) $previous->price));
            $difference = (float) $current->price - (float) $previous->price;
            $change = __('Unchanged');

            if (abs($difference) >= 0.005) {
                $change = ($difference < 0 ? __('Down') : __('Up')).' '.self::formatPrice($url, abs($difference));

                if ((float) $previous->price > 0) {
                    $change .= ' ('.round(abs($difference) / (float) $previous->price * 100, 2).'%)';
                }
            }

            $message->field(__('Price change'), $change);
        }

        if ($url->product?->notify_price > 0) {
            $message->field(__('Your target price'), self::formatPrice($url, (float) $url->product->notify_price));
        }

        if ($url->product?->notify_percent > 0) {
            $message->field(__('Your drop target'), __(':percent% below the first recorded price', [
                'percent' => (float) $url->product->notify_percent,
            ]), false);
        }

        return $message;
    }

    /**
     * Stock events can precede the new price record, so label historical prices explicitly.
     */
    public static function forStockAlert(Url $url): self
    {
        $message = self::forProduct($url, __('Back in stock'));
        /** @var Price|null $price */
        $price = $url->prices()->reorder()->orderByDesc('created_at')->orderByDesc('id')->first();

        if ($price) {
            $message->field(__('Last recorded price'), self::formatPrice($url, (float) $price->price));
            $message->field(__('Price recorded'), '<t:'.$price->created_at->getTimestamp().':f>', false);
        }

        return $message;
    }

    /**
     * Add structured details while keeping Discord's field limits in one place.
     */
    public function field(string $name, string $value, bool $inline = true): self
    {
        $this->fields[] = ['name' => $name, 'value' => $value, 'inline' => $inline];

        return $this;
    }

    /**
     * Additional embed properties consumed only by the Discord channel.
     *
     * @return array<string, mixed>
     */
    public function toEmbedDetails(): array
    {
        $fields = $this->fields;
        // The embed URL links the store listing, so only price history needs a field.
        $history = '[View price history](<'.$this->historyUrl.'>)';

        if ($this->historyUrl !== '' && mb_strlen($history) <= 1024) {
            $fields[] = ['name' => __('Price history'), 'value' => $history, 'inline' => false];
        }

        $remaining = 6000 - mb_strlen(Str::limit($this->title, 256, ''))
            - mb_strlen(Str::limit($this->content, 4096, '')) - mb_strlen('PriceBuddy');
        $embedFields = [];

        foreach (array_slice($fields, 0, 25) as $field) {
            if ($remaining < 2) {
                break;
            }

            $name = Str::limit($field['name'], min(256, $remaining - 1), '');
            $value = Str::limit($field['value'], min(1024, $remaining - mb_strlen($name)), '');

            if ($name === '' || $value === '') {
                continue;
            }

            $embedFields[] = ['name' => $name, 'value' => $value, 'inline' => $field['inline']];
            $remaining -= mb_strlen($name) + mb_strlen($value);
        }

        $embed = [
            'fields' => $embedFields,
            'footer' => ['text' => 'PriceBuddy'],
            'timestamp' => now()->toIso8601String(),
        ];

        if ($this->thumbnailUrl && filter_var($this->thumbnailUrl, FILTER_VALIDATE_URL)
            && in_array(parse_url($this->thumbnailUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
            $embed['thumbnail'] = ['url' => $this->thumbnailUrl];
        }

        return $embed;
    }

    /**
     * Keep full product names in the description rather than the short card title.
     */
    protected static function forProduct(Url $url, string $title): self
    {
        $message = new self(self::escapeMarkdown($url->product->title ?? __('Unknown product')));
        $message->title($title)->url($url->buy_url);
        $message->thumbnailUrl = $url->product?->image;
        $publicUrl = rtrim(
            AppSettings::new()->public_url ?: config('app.url'),
            '/'
        );

        $message->historyUrl = $url->product?->view_url
            ? $publicUrl.'/'.ltrim($url->product->view_url, '/')
            : '';
        $message->field(__('Store'), self::escapeMarkdown((string) $url->store_name));
        $message->field(__('Availability'), $url->getAvailabilityStatus()?->getLabel() ?? __('In stock'));

        return $message;
    }

    /**
     * Mark the embed as a test send, so it cannot be mistaken for a real alert.
     */
    public function asTest(): self
    {
        $this->title = __('Test').': '.$this->title;

        return $this;
    }

    /**
     * Escape Discord markdown in scraped text, so a store page cannot add formatting
     * or a masked link to the embed.
     */
    public static function escapeMarkdown(string $text): string
    {
        return (string) preg_replace('/([\\\\*_~`|>\[\]])/', '\\\\$1', $text);
    }

    protected static function formatPrice(Url $url, float $price): string
    {
        return CurrencyHelper::toString($price, locale: $url->store?->locale, iso: $url->store?->currency);
    }
}
