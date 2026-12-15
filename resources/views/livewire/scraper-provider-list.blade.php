<section class="pb-panel pb-providers" aria-labelledby="pb-providers-heading">
    <header class="pb-panel__head">
        <div>
            <h2 id="pb-providers-heading" class="pb-panel__title">{{ __('Scraper providers') }}</h2>
            <p class="pb-panel__sub">{{ __("Services that fetch pages for a store. Pick one in a store's scraper settings.") }}</p>
        </div>
        <button type="button" class="pb-btn-neutral" wire:click="mountAction('addProvider')">
            <x-filament::icon icon="heroicon-m-plus" class="h-4 w-4" />{{ __('Add provider') }}
        </button>
    </header>

    @forelse ($this->rows as $row)
        <div class="pb-providers__row" wire:key="provider-{{ $row['id'] }}">
            {{-- The name button is the one keyboard and screen reader target. The tile is a second, mouse-only target. --}}
            <button type="button" class="pb-providers__tile" style="background-color: {{ $row['colour'] }}" tabindex="-1" aria-hidden="true" wire:click="mountAction('edit', { id: {{ $row['id'] }} })">{{ $row['monogram'] }}</button>
            <div class="pb-providers__main">
                <button type="button" class="pb-providers__name" wire:click="mountAction('edit', { id: {{ $row['id'] }} })">{{ $row['name'] }}</button>
                @if ($row['problem'])
                    <div class="pb-providers__line pb-providers__line--warn">{{ $row['problem'] }}</div>
                @else
                    <div class="pb-providers__line">{{ $row['summary'] ? $row['typeLabel'].' · '.$row['summary'] : $row['typeLabel'] }}</div>
                @endif
            </div>
            <div class="pb-providers__use">
                {{ $row['storeCount'] > 0 ? trans_choice('Used by :count store|Used by :count stores', $row['storeCount'], ['count' => $row['storeCount']]) : __('Not used') }}
            </div>
            <button
                type="button"
                role="switch"
                class="pb-providers__switch"
                aria-checked="{{ $row['enabled'] ? 'true' : 'false' }}"
                aria-label="{{ __('Enable :name', ['name' => $row['name']]) }}"
                wire:click="toggle({{ $row['id'] }})"
            ></button>
            <x-filament::dropdown placement="bottom-end">
                <x-slot name="trigger">
                    <x-filament::icon-button
                        icon="heroicon-m-ellipsis-horizontal"
                        color="gray"
                        :label="__('Actions for :name', ['name' => $row['name']])"
                        aria-haspopup="menu"
                    />
                </x-slot>

                <x-filament::dropdown.list>
                    <x-filament::dropdown.list.item icon="heroicon-m-pencil-square" wire:click="mountAction('edit', { id: {{ $row['id'] }} })">
                        {{ __('Edit') }}
                    </x-filament::dropdown.list.item>
                </x-filament::dropdown.list>
                <x-filament::dropdown.list>
                    <x-filament::dropdown.list.item icon="heroicon-m-trash" color="danger" wire:click="mountAction('delete', { id: {{ $row['id'] }} })">
                        {{ __('Delete') }}
                    </x-filament::dropdown.list.item>
                </x-filament::dropdown.list>
            </x-filament::dropdown>
        </div>
    @empty
        <p class="pb-panel__empty">{{ __('No scraper providers yet. Add one to use it for a store.') }}</p>
    @endforelse

    {{-- The settings page puts this list inside its own form. A form inside a form is
         dropped by the browser, so the modals and their form move to the body. --}}
    @teleport('body')
        <div>
            <x-filament-actions::modals />
        </div>
    @endteleport
</section>
