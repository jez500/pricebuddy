<?php

namespace App\Livewire;

use App\Models\ScraperProviderInstance;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\StaticAction;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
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
                    $provider->hasUndecryptableSecret() => __('Key cannot be decrypted'),
                    ! $provider->isConfigured() => __('Not configured'),
                    default => null,
                };

                return $this->row($instance, $provider->typeLabel(), $provider->summary(), $metadata->monogram, $metadata->colour, $problem);
            })
            ->all();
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
     * A placeholder. The add modal replaces it.
     */
    public function addProviderAction(): Action
    {
        return Action::make('addProvider')
            ->label(__('Add provider'))
            ->authorize(fn (): bool => (bool) auth()->user()?->isAdmin());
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
            ->modalSubmitAction(fn (StaticAction $action, array $arguments) => $this->instanceFor($arguments)->storeCount() > 0 ? false : $action)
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
