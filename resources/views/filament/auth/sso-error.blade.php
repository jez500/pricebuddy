{{-- Shown above the login form when a single sign-on login fails. --}}
<div role="alert" class="flex gap-3 rounded-xl bg-danger-50 p-4 ring-1 ring-danger-600/20 dark:bg-danger-400/10 dark:ring-danger-400/30">
    <x-filament::icon
        icon="heroicon-m-x-circle"
        class="h-5 w-5 shrink-0 text-danger-600 dark:text-danger-400"
    />
    <div class="text-sm">
        <p class="font-semibold text-danger-700 dark:text-danger-300">{{ __('Single sign-on failed') }}</p>
        <p class="mt-1 text-danger-700 dark:text-danger-300">{{ $message }}</p>
    </div>
</div>
