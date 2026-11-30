{{--
    The admin actions of one listing, in a menu, so each row shows Buy and one
    button, and Delete does not sit next to Edit. Each item mounts the widget
    action, so Delete still asks for confirmation.
--}}
<x-filament::dropdown placement="bottom-end" class="pb-where__menu">
    <x-slot name="trigger">
        {{-- The panel shows and hides through its style attribute, so the trigger watches it for aria-expanded. --}}
        <x-filament::icon-button
            icon="heroicon-m-ellipsis-horizontal"
            color="gray"
            class="pb-where__menu-trigger"
            :label="__('Actions for :store', ['store' => $store])"
            :tooltip="__('More actions')"
            aria-haspopup="menu"
            aria-expanded="false"
            x-init="const button = $el; const panel = $el.closest('.fi-dropdown')?.querySelector('.fi-dropdown-panel'); if (panel) { new MutationObserver(() => button.setAttribute('aria-expanded', panel.style.display !== 'none' ? 'true' : 'false')).observe(panel, { attributes: true, attributeFilter: ['style'] }) }"
        />
    </x-slot>

    <x-filament::dropdown.list>
        <x-filament::dropdown.list.item icon="heroicon-m-arrow-path" wire:click="mountAction('fetch', { url: {{ (int) $urlId }} })">
            {{ __('Check now') }}
        </x-filament::dropdown.list.item>
        <x-filament::dropdown.list.item icon="heroicon-m-pencil-square" wire:click="mountAction('edit', { url: {{ (int) $urlId }} })">
            {{ __('Edit listing') }}
        </x-filament::dropdown.list.item>
    </x-filament::dropdown.list>

    <x-filament::dropdown.list>
        <x-filament::dropdown.list.item icon="heroicon-m-trash" color="danger" wire:click="mountAction('delete', { url: {{ (int) $urlId }} })">
            {{ __('Delete listing') }}
        </x-filament::dropdown.list.item>
    </x-filament::dropdown.list>
</x-filament::dropdown>
