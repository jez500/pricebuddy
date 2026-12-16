<?php

namespace App\Filament\Resources\StoreResource\Actions;

use App\Actions\CreateStoreAction;
use App\Enums\Icons;
use App\Filament\Resources\StoreResource;
use App\Models\Store;
use App\Rules\ImportStore;
use App\Services\Helpers\ScraperServiceOptions;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Illuminate\Support\Arr;

class ImportStoreAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'import_store';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('Import'));

        $this->successNotificationTitle(__('Store created'));

        $this->failureNotificationTitle(__('Unable to create store'));

        $this->modalHeading(__('Import store from export'));

        $this->icon(Icons::Import->value);

        $this->schema([
            Textarea::make('json')
                ->label(__('JSON to import'))
                ->rows(15)
                ->extraInputAttributes(['class' => 'font-mono text-sm'])
                ->rules([new ImportStore]),
            Toggle::make('edit_after_save')
                ->label(__('Edit store after saving'))
                ->default(false),
        ]);

        $this->color('gray');

        $this->keyBindings(['mod+i']);

        $this->action(function (array $data): void {
            $attributes = json_decode(data_get($data, 'json'), true);
            $editAfterSave = data_get($data, 'edit_after_save', false);

            // Price adjustments are the tax and shipping of whoever buys, not part of the store.
            Arr::forget($attributes, 'settings.price_adjustments');

            $requestedService = data_get($attributes, 'settings.scraper_service');
            $requestedType = Arr::pull($attributes, 'scraper_service_type');

            $resolvedService = ScraperServiceOptions::resolveImported($requestedService, $requestedType);
            Arr::set($attributes, 'settings.scraper_service', $resolvedService);

            if ($store = (new CreateStoreAction)($attributes)) {
                $this->success();
                self::warnWhenProviderWasNotFound($requestedService, $requestedType, $resolvedService);
                self::warnWhenProviderIsNotEnabled($store);
                self::warnWhenBilledProviderWasDropped($store, $resolvedService);

                if ($editAfterSave) {
                    $this->redirect(StoreResource::getUrl('edit', ['record' => $store]));
                } else {
                    $this->redirect(StoreResource::getUrl('index'));
                }
            } else {
                $this->failure();
            }
        });
    }

    /**
     * An export names a provider instance by key and type. When this install has no such
     * instance the store gets the default service instead, never another provider. Say so.
     */
    protected static function warnWhenProviderWasNotFound(mixed $requestedService, mixed $requestedType, string $resolvedService): void
    {
        if (! is_string($requestedService) || $requestedService === $resolvedService) {
            return;
        }

        Notification::make()
            ->warning()
            ->title(__('This install has no scraper provider :provider of type :type. The store was imported with the default scraper service. Ask an admin to pick a provider.', [
                'provider' => $requestedService,
                'type' => is_string($requestedType) ? $requestedType : __('unknown'),
            ]))
            ->persistent()
            ->send();
    }

    /**
     * Only an admin puts a store on a billed provider, so a non-admin import saves the
     * store with the default service instead (see Store::booted()). Say so.
     */
    protected static function warnWhenBilledProviderWasDropped(Store $store, mixed $requestedService): void
    {
        if (! is_string($requestedService) || $requestedService === $store->scraper_service) {
            return;
        }

        $provider = resolve(ScraperProviderRegistry::class)->get($requestedService);

        if ($provider === null || ! $provider->isBilled()) {
            return;
        }

        Notification::make()
            ->warning()
            ->title(__('Only an admin can put a store on the paid scraper provider :provider. The store was imported with the default scraper service. Ask an admin to change it.', ['provider' => $provider->label()]))
            ->persistent()
            ->send();
    }

    /**
     * An import keeps a provider that is not enabled on this install, so the store
     * works once the provider is turned on. Say so.
     */
    protected static function warnWhenProviderIsNotEnabled(Store $store): void
    {
        $provider = resolve(ScraperProviderRegistry::class)->get($store->scraper_service);

        if ($provider === null || $provider->isEnabled()) {
            return;
        }

        Notification::make()
            ->warning()
            ->title(__('The scraper provider :provider is not enabled. Turn it on in the settings to scrape this store.', ['provider' => $provider->label()]))
            ->persistent()
            ->send();
    }
}
