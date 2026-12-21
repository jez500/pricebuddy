<?php

namespace App\Livewire;

use App\Enums\ScraperProviderCost;
use App\Enums\ScraperProviderKind;
use App\Filament\Forms\ScraperProviderFields;
use App\Models\ScraperProviderInstance;
use App\Services\Helpers\AffiliateHelper;
use App\Services\Helpers\SecretSettingsHelper;
use App\Services\Scrapers\Providers\ScraperProvider;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The scraper provider instances an admin added, with a toggle and a row menu.
 */
class ScraperProviderList extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    /**
     * The view teleports the action modals to the body, outside this component's
     * root element. Filament looks for a partial only inside the root, so a
     * partial render would not open a modal. A full render updates the teleport.
     */
    public function hydrate(): void
    {
        $this->forceRender();
    }

    /**
     * @return list<array{id: int, key: string, name: string, typeLabel: string, summary: ?string, monogram: string, colour: string, enabled: bool, storeCount: int, problem: ?string}>
     */
    #[Computed]
    public function rows(): array
    {
        $registry = app(ScraperProviderRegistry::class);

        return ScraperProviderInstance::query()
            ->orderBy('name')
            ->orderBy('key')
            ->get()
            ->map(function (ScraperProviderInstance $instance) use ($registry): array {
                $type = $registry->type($instance->type);

                if ($type === null) {
                    return $this->row($instance, $instance->type, null, '?', '#667085', __('Unknown provider type'));
                }

                $provider = (clone $type)->bindInstance($instance);
                $metadata = $provider->metadata();

                $problem = match (true) {
                    $this->hasUndecryptableSecret($provider, $instance) => __('Key cannot be decrypted'),
                    ! $provider->isConfigured() => __('Not configured'),
                    default => null,
                };

                return $this->row($instance, $provider->typeLabel(), $provider->summary(), $metadata->monogram, $metadata->colour, $problem);
            })
            ->all();
    }

    /**
     * Whether a stored secret cannot be decrypted, whether or not the instance is enabled.
     */
    protected function hasUndecryptableSecret(ScraperProvider $provider, ScraperProviderInstance $instance): bool
    {
        $stored = is_array($instance->settings) ? $instance->settings : [];

        foreach ($provider->secretFields() as $field) {
            $value = $stored[$field] ?? null;

            if (is_string($value) && filled($value) && SecretSettingsHelper::decrypt($value) === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{id: int, key: string, name: string, typeLabel: string, summary: ?string, monogram: string, colour: string, enabled: bool, storeCount: int, problem: ?string}
     */
    protected function row(ScraperProviderInstance $instance, string $typeLabel, ?string $summary, string $monogram, string $colour, ?string $problem): array
    {
        return [
            'id' => $instance->id,
            'key' => $instance->key,
            'name' => $instance->name,
            'typeLabel' => $typeLabel,
            'summary' => $summary,
            'monogram' => $monogram,
            'colour' => $colour,
            'enabled' => $instance->enabled,
            'storeCount' => $instance->storeCount(),
            'problem' => $problem,
        ];
    }

    public function toggle(int $id): void
    {
        $this->authorizeAdmin();

        $instance = ScraperProviderInstance::query()->findOrFail($id);
        $instance->update(['enabled' => ! $instance->enabled]);

        unset($this->rows);
    }

    /**
     * The catalogue of provider types. Each "Add" button replaces it with the create form.
     */
    public function addProviderAction(): Action
    {
        return Action::make('addProvider')
            ->label(__('Add provider'))
            ->authorize(fn (): bool => (bool) auth()->user()?->isAdmin())
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading(__('Add a scraper provider'))
            ->modalContent(fn (): View => view('livewire.scraper-provider-catalogue', $this->catalogue()))
            ->modalSubmitAction(false)
            ->modalCancelAction(false);
    }

    public function createAction(): Action
    {
        return $this->providerFormAction('create')
            ->modalContent(new HtmlString(
                '<button type="button" class="pb-provider-form__back" wire:click="replaceMountedAction(\'addProvider\')">'
                .'<span class="pb-provider-form__arrow" aria-hidden="true">←</span> '.e(__('All providers'))
                .'</button>'
            ))
            ->schema(fn (array $arguments): array => ScraperProviderFields::make($this->typeFor($arguments['type'] ?? null), null))
            ->modalSubmitActionLabel(__('Add provider'))
            ->action(function (array $arguments, array $data): void {
                $this->authorizeAdmin();

                $type = $this->typeFor($arguments['type'] ?? null);

                ScraperProviderInstance::createWithNextKey($type->typeKey(), [
                    'name' => $data['name'],
                    'enabled' => (bool) ($data['enabled'] ?? false),
                    'settings' => ScraperProviderFields::prepareSecrets($type, $data['settings'] ?? [], []),
                ]);

                unset($this->rows);

                Notification::make('provider_added')
                    ->title(__('Provider added'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Edit an instance. The key and the type never change, so stores keep their provider.
     */
    public function editAction(): Action
    {
        return $this->providerFormAction('edit')
            ->schema(function (array $arguments): array {
                $instance = $this->instanceFor($arguments);

                return ScraperProviderFields::make($this->typeFor($instance->type), $instance);
            })
            ->fillForm(function (array $arguments): array {
                $instance = $this->instanceFor($arguments);

                return [
                    'name' => $instance->name,
                    'enabled' => $instance->enabled,
                    'settings' => ScraperProviderFields::fillableSettings($this->typeFor($instance->type), $instance),
                ];
            })
            ->modalSubmitActionLabel(__('Save changes'))
            ->action(function (array $arguments, array $data): void {
                $this->authorizeAdmin();

                $instance = $this->instanceFor($arguments);
                $stored = is_array($instance->settings) ? $instance->settings : [];

                $instance->update([
                    'name' => $data['name'],
                    'enabled' => (bool) ($data['enabled'] ?? false),
                    'settings' => ScraperProviderFields::prepareSecrets($this->typeFor($instance->type), $data['settings'] ?? [], $stored),
                ]);

                unset($this->rows);

                Notification::make('provider_saved')
                    ->title(__('Provider saved'))
                    ->success()
                    ->send();
            });
    }

    /**
     * The modal shared by the create and edit forms: the type as the heading, and its
     * cost and links as the description.
     */
    protected function providerFormAction(string $name): Action
    {
        return Action::make($name)
            ->authorize(fn (): bool => (bool) auth()->user()?->isAdmin())
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading(fn (array $arguments): string => $this->typeForAction($arguments)->typeLabel())
            ->modalDescription(fn (array $arguments): Htmlable => $this->typeLinks($this->typeForAction($arguments)));
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function typeForAction(array $arguments): ScraperProvider
    {
        return $this->typeFor(isset($arguments['id']) ? $this->instanceFor($arguments)->type : ($arguments['type'] ?? null));
    }

    /**
     * The cost of a type, then links to its docs, pricing and sign-up pages.
     */
    protected function typeLinks(ScraperProvider $type): Htmlable
    {
        $metadata = $type->metadata();
        $links = [
            [__('Docs'), $metadata->docsUrl],
            [__('Pricing'), $metadata->pricingUrl],
            [__('Sign up'), $metadata->signupUrl],
        ];

        $parts = [e($metadata->cost->label())];
        $title = AffiliateHelper::new()->hasProviderAffiliate($type->typeKey())
            ? ' title="'.e(__('Support PriceBuddy with this affiliate link')).'"'
            : '';

        foreach ($links as [$label, $url]) {
            if ($url !== null) {
                $parts[] = '<a href="'.e($url).'" target="_blank" rel="noopener"'.$title.' class="pb-provider-form__link">'.e($label).'</a>';
            }
        }

        return new HtmlString(implode(' · ', $parts));
    }

    /**
     * The registered type with key $typeKey. A missing type ends the request with a 404.
     */
    protected function typeFor(mixed $typeKey): ScraperProvider
    {
        $type = is_string($typeKey) ? app(ScraperProviderRegistry::class)->type($typeKey) : null;

        abort_if($type === null, 404);

        return $type;
    }

    /**
     * What the catalogue shows: the kind filters and one entry per registered type.
     *
     * @return array{filters: list<array{key: string, label: string, count: int}>, types: list<array{key: string, label: string, description: string, monogram: string, colour: string, kind: string, free: bool, pills: list<string>, search: string, added: int}>}
     */
    protected function catalogue(): array
    {
        /** @var array<string, int> $added */
        $added = ScraperProviderInstance::query()
            ->selectRaw('type, count(*) as aggregate')
            ->groupBy('type')
            ->pluck('aggregate', 'type')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();

        $types = collect(app(ScraperProviderRegistry::class)->types())
            ->map(function (ScraperProvider $type) use ($added): array {
                $metadata = $type->metadata();

                return [
                    'key' => $type->typeKey(),
                    'label' => $type->typeLabel(),
                    'description' => $type->description(),
                    'monogram' => $metadata->monogram,
                    'colour' => $metadata->colour,
                    'kind' => $metadata->kind->value,
                    'free' => $metadata->cost !== ScraperProviderCost::Paid,
                    'pills' => array_values(array_filter([
                        $metadata->cost->label(),
                        ...$metadata->features,
                        $metadata->sites === null ? null : implode(', ', $metadata->sites),
                    ])),
                    'search' => $metadata->searchText($type->typeLabel()),
                    'added' => $added[$type->typeKey()] ?? 0,
                ];
            })
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $filters = [['key' => 'all', 'label' => __('All'), 'count' => $types->count()]];

        foreach (ScraperProviderKind::cases() as $kind) {
            $filters[] = ['key' => $kind->value, 'label' => $kind->label(), 'count' => $types->where('kind', $kind->value)->count()];
        }

        $filters[] = ['key' => 'free', 'label' => __('Free or self-hosted'), 'count' => $types->where('free', true)->count()];

        return ['filters' => $filters, 'types' => $types->all()];
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')
            ->authorize(fn (): bool => (bool) auth()->user()?->isAdmin())
            ->requiresConfirmation()
            ->modalHeading(__('Delete provider'))
            ->modalDescription(function (array $arguments): string {
                $count = $this->instanceFor($arguments)->storeCount();

                return $count > 0
                    ? trans_choice('Used by :count store. Move it to another provider first.|Used by :count stores. Move them to another provider first.', $count, ['count' => $count])
                    : __('This removes the provider. This cannot be undone.');
            })
            ->modalSubmitAction(fn (Action $action, array $arguments) => $this->instanceFor($arguments)->storeCount() > 0 ? false : $action)
            ->action(function (array $arguments): void {
                $instance = $this->instanceFor($arguments);

                if ($instance->storeCount() > 0) {
                    return;
                }

                $instance->delete();
                unset($this->rows);

                Notification::make('provider_deleted')
                    ->title(__('Provider deleted'))
                    ->success()
                    ->send();
            });
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function instanceFor(array $arguments): ScraperProviderInstance
    {
        return ScraperProviderInstance::query()->findOrFail($arguments['id'] ?? 0);
    }

    protected function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    public function render(): View
    {
        return view('livewire.scraper-provider-list');
    }
}
