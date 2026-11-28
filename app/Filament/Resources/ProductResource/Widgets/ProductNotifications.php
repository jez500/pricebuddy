<?php

namespace App\Filament\Resources\ProductResource\Widgets;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Actions\TestNotificationAction;
use App\Models\Product;
use App\Services\Helpers\CurrencyHelper;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;

/**
 * The alerts set on a product, each with a button that sends a test of that alert.
 * Shown in the "Overview" tab of the product page.
 */
class ProductNotifications extends Widget implements HasActions, HasForms
{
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
            filled($product->notify_price) ? [
                'label' => __('Target price'),
                'value' => __('At or below :price', ['price' => CurrencyHelper::toString($product->notify_price)]),
                'type' => TestNotificationAction::TYPE_PRICE,
            ] : null,
            filled($product->notify_percent) ? [
                'label' => __('Price drop'),
                'value' => __(':percent% below the first price', ['percent' => rtrim(rtrim(number_format((float) $product->notify_percent, 2, '.', ''), '0'), '.')]),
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

    public function getEditUrl(): ?string
    {
        /** @var Product $product */
        $product = $this->record;

        return auth()->user()?->can('update', $product)
            ? ProductResource::getUrl('edit', ['record' => $product])
            : null;
    }

    public function testNotificationAction(): Action
    {
        return TestNotificationAction::make()->record($this->record);
    }
}
