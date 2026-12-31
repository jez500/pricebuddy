<?php

namespace App\Filament\Resources\ProductResource\Widgets;

use App\Enums\Icons;
use App\Filament\Concerns\InteractsWithSearchProgress;
use App\Filament\Traits\HasLoadingMessage;
use App\Jobs\CacheSearchResults;
use App\Models\Product;
use App\Services\SearchService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Widgets\Widget;
use Livewire\Attributes\Url;

/**
 * @property Schema $form
 */
class CreateViaSearchForm extends Widget implements HasActions, HasForms
{
    use HasLoadingMessage;
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithSearchProgress;

    protected $listeners = [
        'refreshSearchForm' => '$refresh',
    ];

    protected string $view = 'filament.resources.product-resource.widgets.create-via-search';

    public ?array $data = [];

    #[Url]
    public ?string $searchQuery = null;

    public ?string $progressPrefix = null;

    public array $filters = [];

    public array $results = [];

    public ?Product $product = null;

    /**
     * Url of the page this component is embedded on.
     */
    public string $pageUrl = '/admin/products/create';

    public static function canView(): bool
    {
        return SearchService::canSearch();
    }

    public function mount(): void
    {
        // If the component is mounted from a product page, we want to set
        // the search query to the product title.
        if ($this->product && ! $this->searchQuery) {
            $this->searchQuery = $this->product->title;
            $this->pageUrl = $this->product->view_url;
        }

        // Populate the form and setup the log.
        $this->form->fill(['keyword' => $this->searchQuery]);
        $this->progressLog[] = ['message' => __('Ready to search'), 'timestamp' => now()];

        // If query exists, save that kicks off the search.
        if (! empty($this->searchQuery)) {
            $this->save();
        }
    }

    public function form(Schema $schema): Schema
    {
        $prefix = SearchService::getSearchPrefix();

        return $schema
            ->components([
                Section::make('product_search')
                    ->description($this->product
                        ? null
                        : __('Search for a product on the web and create a new product from the search results.')
                    )
                    ->heading($this->product
                        ? null
                        : __('Search via the web'))
                    ->columns(1)
                    ->schema([
                        TextInput::make('keyword')
                            ->label(__('Product name'))
                            ->hintIcon(Icons::Help->value, $prefix !== ''
                                ? __('Search query will be prefixed with: ":prefix"', ['prefix' => $prefix])
                                : __('Search query to get results')
                            )
                            ->autocomplete()
                            ->required(),

                    ])
                    ->footerActions([
                        Action::make('search_now')
                            ->label(__('Start a search'))
                            ->icon('heroicon-m-magnifying-glass')
                            ->submit('form'),
                    ]),
            ])

            ->statePath('data');
    }

    public function save()
    {
        $this->form->validate();
        $formSearchQuery = $this->getSearchKeywordFromForm();

        // To prevent issues with livewire not refreshing the page we
        // simply redirect to the page to refresh the component.
        if ($this->searchQuery !== $formSearchQuery && ! empty($formSearchQuery) && ! empty($this->searchQuery)) {
            $this->redirect($this->pageUrl.'?searchQuery='.$formSearchQuery);

            return;
        }

        $this->searchQuery = $formSearchQuery;
        $this->showLog = ! empty($this->searchQuery);

        if (! $this->searchQuery) {
            return;
        }

        // Poll the search we dispatch here until the user submits another one.
        $prefix = SearchService::getSearchPrefix();
        if ($this->progressPrefix !== null && $this->progressPrefix !== $prefix) {
            $this->inProgress = false;
            $this->isComplete = false;
            $this->progressLog = [];
        }
        $this->progressPrefix = $prefix;

        $service = $this->makeProgressSearchService($this->searchQuery);

        if ($inProgress = $service->getInProgress()) {
            $this->inProgress = $inProgress;

            Notification::make('searchJobAlreadyInProgress')
                ->title(__('Search job already in progress'))
                ->body(__('Started :ago', ['ago' => Carbon::parse($inProgress)->diffForHumans()]))
                ->warning()
                ->send();
        }

        if ($service->getIsComplete() || $this->inProgress) {
            $this->syncProgressFromService();

            return;
        }

        // The cached result may have expired since the last poll.
        if ($this->isComplete) {
            $this->progressLog = [];
        }

        // Avoid empty log.
        $this->progressLog[] = ['message' => __('Preparing to search'), 'timestamp' => now()];

        $this->isComplete = false;
        if (! CacheSearchResults::dispatchWebSearch($this->searchQuery, $this->progressPrefix)) {
            Notification::make('searchJobAlreadyInProgress')
                ->title(__('Search job already in progress'))
                ->warning()
                ->send();

            return;
        }

        $this->inProgress = now()->toDateTimeString();
        $this->progressLog[] = ['message' => __('Dispatching search job for ":query"', ['query' => $this->searchQuery]), 'timestamp' => now()];

        Notification::make('searchJobDispatched')
            ->title(__('Search job dispatched'))
            ->success()
            ->send();
    }

    protected function makeProgressSearchService(string $searchQuery): SearchService
    {
        return SearchService::new($searchQuery, $this->progressPrefix);
    }

    protected function resolveProgressSearchQuery(): ?string
    {
        return $this->searchQuery ?: $this->getSearchKeywordFromForm();
    }

    protected function getSearchKeywordFromForm(): string
    {
        return data_get($this->data, 'keyword', '');
    }
}
