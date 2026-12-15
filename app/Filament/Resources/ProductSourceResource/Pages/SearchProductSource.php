<?php

namespace App\Filament\Resources\ProductSourceResource\Pages;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Actions\DeleteAction;
use App\Enums\Icons;
use App\Filament\Actions\BaseAction;
use App\Filament\Concerns\InteractsWithSearchProgress;
use App\Filament\Resources\ProductResource\Widgets\CreateViaSearchTable;
use App\Filament\Resources\ProductSourceResource;
use App\Filament\Resources\ProductSourceResource\Widgets\ProductSourceScrapeDebugWidget;
use App\Jobs\CacheSearchResults;
use App\Models\ProductSource;
use App\Services\SearchService;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * @method ProductSource getRecord()
 */
class SearchProductSource extends EditRecord
{
    use InteractsWithSearchProgress;

    protected static string $resource = ProductSourceResource::class;

    protected static ?string $title = 'Search Product Source';

    protected string $view = 'filament.resources.product-source-resource.pages.search-product-source';

    public ?string $searchQuery = null;

    protected $listeners = [
        'refreshProgress' => 'refreshProgress',
    ];

    public function getTitle(): string|Htmlable
    {
        return __('Search :source', ['source' => $this->record->name ?? __('Product Source')]);
    }

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->record->refresh();

        // Get search query from route parameter or session
        $this->searchQuery = request()->route('search') ?? session()->get('product_source_search_query');

        $this->form->fill([
            'search_query' => $this->searchQuery,
        ]);

        // Initialize progress log
        $this->progressLog[] = ['message' => __('Ready to search'), 'timestamp' => now()];

        // If we have a search query, trigger the search
        if ($this->searchQuery) {
            $this->executeSearch();
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Search Configuration'))
                    ->description(__('Search for products using this product source'))
                    ->schema([
                        TextInput::make('search_query')
                            ->label(__('Search Query'))
                            ->hintIcon(Icons::Help->value, __('Enter a search term to find products'))
                            ->required()
                            ->placeholder(__('e.g., laptop, phone, etc.')),
                    ])
                    ->columns(1),
            ]);
    }

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        $this->authorizeAccess();

        $this->searchQuery = data_get($this->data, 'search_query', '');

        // Save search query to session
        session()->put('product_source_search_query', $this->searchQuery);

        // Execute the search
        $this->executeSearch();

        $this->redirect($this->getRedirectUrl());
    }

    protected function executeSearch(): void
    {
        if (empty($this->searchQuery)) {
            return;
        }

        $this->showLog = ! empty($this->searchQuery);

        $source = $this->getRecord();

        $service = SearchService::new($this->searchQuery)->setProductSource($source);

        if ($inProgress = $service->getInProgress()) {
            $this->inProgress = $inProgress;

            Notification::make('searchJobAlreadyInProgress')
                ->title(__('Search job already in progress'))
                ->body(__('Started :ago', ['ago' => Carbon::parse($inProgress)->diffForHumans()]))
                ->warning()
                ->send();
        }

        if ($isComplete = $service->getIsComplete()) {
            $this->isComplete = $isComplete;
        }

        if ($this->isComplete || $this->inProgress) {
            $this->syncProgressFromService();

            return;
        }

        // Avoid empty log
        if (empty($this->progressLog)) {
            $this->progressLog[] = ['message' => __('Preparing to search'), 'timestamp' => now()];
        }

        $this->inProgress = now()->toDateTimeString();
        $this->progressLog[] = ['message' => __('Dispatching search job for ":query"', ['query' => $this->searchQuery]), 'timestamp' => now()];
        $this->isComplete = false;

        CacheSearchResults::dispatch($this->searchQuery, $source->id);

        Notification::make('searchJobDispatched')
            ->title(__('Search job dispatched'))
            ->success()
            ->send();
    }

    protected function makeProgressSearchService(string $searchQuery): SearchService
    {
        return SearchService::new($searchQuery)->setProductSource($this->getRecord());
    }

    public function getFormActions(): array
    {
        return [
            $this->getSaveFormAction(),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return Action::make('search')
            ->label(__('Search'))
            ->icon('heroicon-m-magnifying-glass')
            ->submit('save')
            ->keyBindings(['mod+s']);
    }

    protected function getHeaderActions(): array
    {
        return [
            BaseAction::make('edit')->icon(Icons::Edit->value)
                ->resourceName('product-sources')
                ->resourceUrl('edit', $this->record)
                ->label(__('Edit')),
            DeleteAction::make()->icon(Icons::Delete->value),
        ];
    }

    protected function getRedirectUrl(): string
    {
        // Redirect back to same page with search query in URL
        return $this->getResource()::getUrl('search', [
            'record' => $this->getRecord(),
            'search' => $this->searchQuery,
        ]);
    }

    protected function getFooterWidgets(): array
    {
        // Only show the table widget if a search has been performed
        if (empty($this->searchQuery)) {
            return [];
        }

        $service = SearchService::new($this->searchQuery)->setProductSource($this->getRecord());
        $params = ['searchQuery' => $this->searchQuery, 'productSource' => $this->getRecord()];

        $widgets = [];

        if ($service->getIsComplete()) {
            $widgets[] = CreateViaSearchTable::make($params);
        }

        if ($service->getInProgress() || $service->getIsComplete()) {
            $widgets[] = ProductSourceScrapeDebugWidget::make($params);
        }

        return $widgets;
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return [
            'sm' => 1,
            'xl' => 1,
        ];
    }

    protected function getFooterWidgetsData(): array
    {
        return [
            'searchQuery' => $this->searchQuery,
            'product' => null,
            'productSource' => $this->getRecord(),
        ];
    }
}
