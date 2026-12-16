@php
    $alerts = $this->getAlerts();
    $editUrl = $this->getEditUrl();
@endphp
<x-filament-widgets::widget class="product-notifications">
    <x-filament::section compact>
        <x-slot name="heading">
            <div class="flex items-center gap-2">
                <x-filament::icon icon="heroicon-m-bell-alert" class="w-4 h-4 text-gray-400 dark:text-gray-500"/>
                {{ __('Notifications') }}
            </div>
        </x-slot>

        @if ($editUrl && ! empty($alerts))
            <x-slot name="afterHeader">
                <x-filament::link :href="$editUrl" size="sm" color="gray">{{ __('Edit') }}</x-filament::link>
            </x-slot>
        @endif

        @if (empty($alerts))
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No alerts are set for this product.') }}</p>
            @if ($editUrl)
                <a href="{{ $editUrl }}" class="pb-btn-neutral mt-3">
                    <x-filament::icon icon="heroicon-m-bell-alert" class="h-4 w-4" />{{ __('Set up alerts') }}
                </a>
            @endif
        @else
            <ul class="divide-y divide-gray-200 dark:divide-white/10 -my-2">
                @foreach ($alerts as $alert)
                    <li class="flex items-center justify-between gap-3 py-2">
                        <div class="min-w-0">
                            <div class="text-sm font-medium text-gray-950 dark:text-white">{{ $alert['label'] }}</div>
                            <div class="text-sm text-gray-500 dark:text-gray-400">{{ $alert['value'] }}</div>
                        </div>
                        <div class="shrink-0">
                            {{ ($this->testNotificationAction)(['type' => $alert['type']]) }}
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>

    <x-filament-actions::modals/>
</x-filament-widgets::widget>
