<?php

namespace App\Filament\Resources\StoreResource\Pages;

use App\Filament\Resources\StoreResource\Actions\ShareStoreAction;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Schemas\Schema;
use Filament\Actions\DeleteAction;
use App\Enums\ScraperService;
use App\Exceptions\AiProviderException;
use App\Exceptions\PriceRecalculationRunningException;
use App\Filament\Resources\StoreResource;
use App\Filament\Traits\HasPhoneFormBar;
use App\Models\Store;
use App\Models\User;
use App\Services\AiConfigHealer;
use App\Services\AiExtractionService;
use App\Services\Helpers\IntegrationHelper;
use App\Services\Helpers\ScraperServiceOptions;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use App\Services\ScrapeUrl;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

class EditStore extends EditRecord
{
    use HasPhoneFormBar;

    protected static string $resource = StoreResource::class;

    /** @var array<string, mixed>|null */
    public ?array $testScrapeResult = null;

    /** @var array<string, mixed>|null */
    public ?array $testAiResult = null;

    public ?string $testUrl = null;

    public ?string $testScraper = null;

    /** @var array<string, mixed>|null */
    public ?array $healPreview = null;

    /**
     * The store's price adjustments before this save, to tell whether saving changed them.
     *
     * @var array<int, mixed>|null
     */
    protected ?array $priceAdjustmentsBeforeSave = null;

    protected function beforeSave(): void
    {
        $this->priceAdjustmentsBeforeSave = $this->getPriceAdjustmentsState();
    }

    /**
     * The price adjustments cannot change while the store's prices are being recalculated:
     * the save is refused, and the form keeps what was typed.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return parent::handleRecordUpdate($record, $data);
        } catch (PriceRecalculationRunningException $e) {
            Notification::make()->title(__('Not saved'))->body($e->getMessage())->warning()->send();

            throw new Halt;
        }
    }

    /**
     * Changed price adjustments apply to new prices. Unless "New prices only" was chosen,
     * past prices are recalculated too, in the background.
     */
    protected function afterSave(): void
    {
        if ($this->getPriceAdjustmentsState() === $this->priceAdjustmentsBeforeSave) {
            return;
        }

        $data = (array) $this->data;

        if (! StoreResource::shouldRecalculatePastPrices($data)) {
            return;
        }

        /** @var Store $store */
        $store = $this->getRecord();

        StoreResource::startPriceRecalculation($store, StoreResource::pastPricesSince($data));
    }

    /**
     * @return array<int, mixed>
     */
    protected function getPriceAdjustmentsState(): array
    {
        /** @var Store $store */
        $store = $this->getRecord();

        return [$store->price_adjustments->toArray(), $store->hasShippingStrategy()];
    }

    public function runScrape(string $url, ?string $scraper = null): void
    {
        $this->authorizeAccess();

        $store = $this->buildUnsavedStore();

        if (filled($scraper)) {
            $store->settings = array_merge((array) $store->settings, ['scraper_service' => $scraper]);
        }

        // A non-admin cannot test-scrape with a billed provider, except the one the store
        // already uses. Checked on the effective value, since the form state can be forced.
        if (! $this->canTestScrapeWith($store->scraper_service)) {
            Notification::make()
                ->title(in_array($store->scraper_service, ScraperServiceOptions::values(), true)
                    ? __('Only an admin can use a paid scraper provider.')
                    : __('This scraper service is not available.'))
                ->warning()
                ->send();

            return;
        }

        // The form state can be forced, so a non-admin also keeps the saved options.
        /** @var Store $saved */
        $saved = $this->getRecord();
        $store->keepSavedOptionsForBilledScrape($saved);

        $this->testUrl = $url;
        $this->testScraper = $store->scraper_service;

        try {
            $scrape = ScrapeUrl::new($url)->scrape([
                'store' => $store,
                'use_cache' => false,
                'with_variants' => true,
            ]);
        } catch (Throwable $e) {
            // @pun-ignore-next-line analyse/undefined/method -- withContext is valid.
            Log::channel('db')->withContext(['url' => $url])
                ->error('Test scrape failed.', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            $this->testScrapeResult = null;
            $this->testAiResult = null;

            Notification::make()->title(__('Scrape failed'))->body(__('Check the store settings and logs.'))->danger()->send();

            return;
        }

        $this->testScrapeResult = $scrape;
        $this->testAiResult = null;
    }

    /**
     * Whether the signed-in user may test-scrape this store with $service.
     */
    public function canTestScrapeWith(mixed $service): bool
    {
        $user = auth()->user();

        /** @var Store $record */
        $record = $this->getRecord();

        return ScraperServiceOptions::canScrapeWith($user instanceof User ? $user : null, $service, $record->scraper_service);
    }

    public function compareWithAi(): void
    {
        $this->authorizeAccess();

        $body = data_get($this->testScrapeResult, 'body');

        if (blank($body)) {
            Notification::make()->title(__('No scraped HTML to analyse'))->warning()->send();

            return;
        }

        $unsavedStore = $this->buildUnsavedStore();
        $provider = IntegrationHelper::getAiProvider($unsavedStore->ai_provider_id);

        if ($provider === null) {
            Notification::make()->title(__('No AI provider configured'))->warning()->send();

            return;
        }

        try {
            $result = AiExtractionService::new()->extract((string) $body, provider: $provider, storeHints: $unsavedStore->ai_hints);
        } catch (AiProviderException) {
            Notification::make()
                ->title(__('AI provider error'))
                ->body(__('Check the AI provider settings and logs.'))
                ->danger()
                ->send();

            return;
        }

        if ($result === null) {
            Notification::make()->title(__('AI found no data in the page'))->warning()->send();

            return;
        }

        $this->testAiResult = [
            'title' => $result->title,
            'description' => $result->description,
            'price' => $result->price,
            'currency' => $result->currency,
            'image' => $result->image,
            'availability' => $result->stockStatus?->getLabel(),
            'confidence' => $result->confidence,
        ];
    }

    /**
     * Healing rewrites page selectors. A provider that returns no HTML has none, so warn
     * and return true.
     */
    protected function refuseHealingForProvider(): bool
    {
        $store = $this->buildUnsavedStore();

        if (resolve(ScraperProviderRegistry::class)->get((string) $store->scraper_service)?->returnsHtml() !== false) {
            return false;
        }

        Notification::make()
            ->title(__('AI healing does not apply to this scraper provider, because it reads no page selectors.'))
            ->warning()
            ->send();

        return true;
    }

    public function previewSelfHeal(?string $url = null): void
    {
        $this->authorizeAccess();

        if ($this->refuseHealingForProvider()) {
            return;
        }

        // Default to the URL that was actually scraped (set by runScrape), so a heal
        // triggered after clicking a product shortcut works even though that path does
        // not fill the test_url form field.
        $url = filled($url) ? $url : (string) $this->testUrl;

        if (blank($url)) {
            Notification::make()->title(__('Run a scrape first'))->warning()->send();

            return;
        }

        $preview = AiConfigHealer::new()->previewForUrl(
            $url,
            $this->buildUnsavedStore(),
            data_get($this->testScrapeResult, 'body'),
        );

        if ($preview === null) {
            Notification::make()->title(__('AI could not build a working config for this URL'))->warning()->send();

            return;
        }

        $this->healPreview = $preview;
    }

    public function applySelfHeal(): void
    {
        $this->authorizeAccess();

        if (blank($this->healPreview) || $this->refuseHealingForProvider()) {
            return;
        }

        foreach (data_get($this->healPreview, 'fields', []) as $field => $slot) {
            data_set($this->data, 'scrape_strategy.'.$field, $slot);
        }

        // Healing never moves a store off a scraper provider, see AiConfigHealer::useBrowserScraper().
        if (data_get($this->healPreview, 'usedBrowser') && data_get($this->data, 'settings.scraper_service', ScraperService::Http->value) === ScraperService::Http->value) {
            data_set($this->data, 'settings.scraper_service', ScraperService::Api->value);
        }

        $this->healPreview = null;

        Notification::make()->title(__('Applied to the form — review the fields and Save'))->success()->send();
    }

    public function discardSelfHeal(): void
    {
        $this->authorizeAccess();

        $this->healPreview = null;
    }

    /**
     * Build a non-persisted Store from the current edit-form state so the test
     * modal scrapes (and renders results) against unsaved config. Public because
     * StoreResource::testForm()'s results view reads it via its viewData closure.
     */
    public function buildUnsavedStore(): Store
    {
        /** @var Store $store */
        $store = $this->getRecord()->replicate();
        $store->forceFill($this->form->getRawState());

        return $store;
    }

    protected function formHeaderActions(): array
    {
        return [
            ShareStoreAction::make(),
            Action::make('test')
                ->label(__('Test'))->color('gray')
                ->icon('heroicon-o-rocket-launch')
                ->modalHeading(__('Test store'))
                ->modalDescription(fn (): string => IntegrationHelper::isAiEnabled()
                    ? __('Dry run the current store settings and compare with AI')
                    : __('Dry run the current store settings'))
                ->modalSubmitAction(false)
                ->modalCancelAction(false)
                ->modalWidth(Width::FiveExtraLarge)
                ->mountUsing(function (EditStore $livewire): void {
                    $livewire->testScrapeResult = null;
                    $livewire->testAiResult = null;
                    $livewire->testUrl = null;
                    $livewire->testScraper = null;
                    $livewire->healPreview = null;
                })
                ->schema(function (Schema $schema): Schema {
                    /** @var Store $store */
                    $store = $this->getRecord();

                    return StoreResource::testForm($schema, $store);
                }),
            DeleteAction::make()->icon('heroicon-o-trash'),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction(),
        ];
    }
}
