<div>
    <button
        type="button"
        x-on:click="moreSettings = ! moreSettings"
        x-bind:aria-expanded="moreSettings ? 'true' : 'false'"
        class="flex items-center gap-1 text-sm font-medium text-primary-600 hover:underline focus:underline focus:outline-none dark:text-primary-400"
    >
        <x-filament::icon
            icon="heroicon-m-chevron-down"
            class="h-4 w-4 transition-transform duration-75"
            x-bind:class="{ 'rotate-180': moreSettings }"
        />
        <span x-show="! moreSettings">{{ __('More settings') }}</span>
        <span x-show="moreSettings" x-cloak>{{ __('Less settings') }}</span>
    </button>
</div>
