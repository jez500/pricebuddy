<?php

namespace App\Filament\Resources\ProductResource\Widgets;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Actions\TestNotificationAction;
use App\Filament\Traits\HasLoadingMessage;
use App\Models\Product;
use App\Services\Helpers\CurrencyHelper;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * The alerts set on a product, each with a button that sends a test of that alert.
 * Shown in the "Overview" tab of the product page.
 */
class ProductNotifications extends Widget implements HasActions, HasForms
{
    use HasLoadingMessage;

    public function getLoadingMessage(): string
    {
        return __('Loading alerts…');
    }

    use InteractsWithActions;
    use InteractsWithForms;

    protected static string $view = 'filament.resources.product-resource.widgets.product-notifications';

    protected int|string|array $columnSpan = 'full';

    public Model|Product|null $record = null;

    /**
     * The alerts set on the product, in the order they are shown.
     *
     * @return array<int, array{label: string, value: string, type: string}>
     */
    public function getAlerts(): array
    {
        /** @var Product $product */
        $product = $this->record;

        return array_values(array_filter([
            // Match Product::shouldNotifyOnPrice(), which ignores a zero threshold.
            ! empty($product->notify_price) ? [
                'label' => __('Target price'),
                'value' => __('At or below :price', ['price' => self::formatPrice((float) $product->notify_price)]),
                'type' => TestNotificationAction::TYPE_PRICE,
            ] : null,
            ! empty($product->notify_percent) ? [
                'label' => __('Price drop'),
                'value' => __(':percent% below the first price', ['percent' => self::trimNumber((float) $product->notify_percent)]),
                'type' => TestNotificationAction::TYPE_PRICE,
            ] : null,
            $product->notify_on_change ? [
                'label' => __('Price change'),
                'value' => __('Every time the price goes up or down'),
                'type' => TestNotificationAction::TYPE_PRICE,
            ] : null,
            $product->notify_in_stock ? [
                'label' => __('Back in stock'),
                'value' => __('When a listing is available again'),
                'type' => TestNotificationAction::TYPE_STOCK,
            ] : null,
        ]));
    }

    /**
     * The price in the store currency. Shows more than the currency's usual decimals
     * when the threshold has them, so the shown price is the one that is checked.
     */
    protected static function formatPrice(float $price): string
    {
        $trimmed = self::trimNumber($price);
        $decimals = str_contains($trimmed, '.') ? strlen(Str::after($trimmed, '.')) : 0;

        if ($decimals <= 2) {
            return CurrencyHelper::toString($price);
        }

        return (string) Number::currency($price, CurrencyHelper::getCurrency(), CurrencyHelper::getLocale(), precision: $decimals);
    }

    /**
     * The number with up to 6 decimals and no trailing zeros, for example 12.5 or 0.125.
     */
    protected static function trimNumber(float $number): string
    {
        return rtrim(rtrim(number_format($number, 6, '.', ''), '0'), '.');
    }

    /**
     * The Alerts tab of the edit form, or null when the user cannot edit the product.
     */
    public function getEditUrl(): ?string
    {
        /** @var Product $product */
        $product = $this->record;

        return auth()->user()?->can('update', $product)
            ? ProductResource::getUrl('edit', ['record' => $product]).'?tab=-alerts-tab'
            : null;
    }

    public function testNotificationAction(): Action
    {
        return TestNotificationAction::make()->record($this->record);
    }
}
