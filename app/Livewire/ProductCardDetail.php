<?php

namespace App\Livewire;

use App\Filament\Resources\ProductResource\Actions\AddUrlAction;
use App\Jobs\UpdateAllPricesJob;
use App\Models\Product;
use Exception;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ProductCardDetail extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    public Product $product;

    public bool $standalone = false;

    public bool $showChart = false;

    public bool $showNextCheck = true;

    /**
     * Render the always-open store comparison used in the dashboard card modal.
     */
    public bool $compare = false;

    public function getRecord(): Product
    {
        return $this->product;
    }

    public function mount(Product $product, bool $standalone = false, bool $showChart = false, bool $showNextCheck = true, bool $compare = false): void
    {
        $this->product = $product;
        $this->standalone = $standalone;
        $this->showChart = $showChart;
        $this->showNextCheck = $showNextCheck;
        $this->compare = $compare;
    }

    public function addUrlAction(): Action
    {
        return AddUrlAction::make('addUrl')
            ->record($this->product)
            ->size('sm');
    }

    public function fetchAction(): Action
    {
        return Action::make('fetch')
            ->label(__('Check now'))
            ->size('sm')
            ->color('gray')
            ->icon('heroicon-o-rocket-launch')
            ->outlined(false)
            ->action(function (): void {
                try {
                    UpdateAllPricesJob::dispatch([$this->product->id]);

                    Notification::make('fetched_prices')
                        ->title(__('Prices updating in the background'))
                        ->success()
                        ->send();

                    $this->dispatch('$refresh');
                } catch (Exception $e) {
                    Notification::make('fetch_failed')
                        ->title(__('Couldn\'t fetch the product, refer to logs'))
                        ->danger()
                        ->send();
                }
            });
    }

    public function editAction(): Action
    {
        return Action::make('edit')
            ->size('sm')
            ->color('gray')
            ->icon('heroicon-o-pencil')
            ->outlined(false)
            ->url(fn () => route('filament.admin.resources.products.edit', ['record' => $this->product->id]));
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')
            ->size('sm')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->outlined(false)
            ->requiresConfirmation(true)
            ->hidden(fn () => auth()->user()->cannot('delete', $this->product))
            ->authorize('delete', $this->product)
            ->action(function () {
                $this->product->delete();

                Notification::make('deleted_product')
                    ->title(__('Product deleted'))
                    ->success()
                    ->send();

                return redirect('/admin');
            });
    }

    /**
     * The dashboard compare modal loads this component lazily, when the modal
     * opens. This shows until it loads.
     */
    public function placeholder(): string
    {
        return '<div class="pb-compare-loading" role="status">'.e(__('Loading listings…')).'</div>';
    }

    public function render(): View
    {
        return $this->compare
            ? view('components.livewire.product-compare')
            : view('components.livewire.product-card-detail');
    }
}
