<x-filament-widgets::widget>
    <div class="space-y-6">
        <x-filament::section :heading="__('Filter price records')" :description="__('Find wrong prices to delete. Deleting a price record updates the chart and statistics. The tracked URL is kept.')">
            <div class="space-y-4">
                {{ $this->filtersForm }}
                <div class="flex flex-wrap gap-3">
                    <x-filament::button wire:click="applyFilters" wire:loading.attr="disabled">
                        {{ __('Apply filters') }}
                    </x-filament::button>
                    <x-filament::button color="gray" wire:click="clearFilters" wire:loading.attr="disabled">
                        {{ __('Clear filters') }}
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>

        {{ $this->table }}
    </div>
</x-filament-widgets::widget>
