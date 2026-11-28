{{-- Single sign-on buttons, shown below the login form. --}}
<div class="grid gap-y-6">
    <div class="flex items-center gap-x-3">
        <div class="h-px flex-1 bg-gray-200 dark:bg-white/10"></div>
        <span class="text-sm text-gray-500 dark:text-gray-400">{{ config('socialment.view.prompt', __('Or')) }}</span>
        <div class="h-px flex-1 bg-gray-200 dark:bg-white/10"></div>
    </div>

    <div class="grid gap-y-3">
        @foreach ($providers as $providerName => $provider)
            <x-filament::button
                tag="a"
                color="gray"
                size="lg"
                :icon="$provider['icon']"
                :href="route('socialment.redirect.panel', ['panelId' => $panel->getId(), 'provider' => $providerName])"
                class="w-full"
            >
                {{ $provider['label'] }}
            </x-filament::button>
        @endforeach
    </div>
</div>
