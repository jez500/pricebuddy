@php
    use Filament\Support\Enums\Width;
@endphp

<x-filament-panels::layout.base :livewire="$livewire">

    @props([
        'after' => null,
        'heading' => null,
        'subheading' => null,
    ])

    <div class="auth-page h-full flex self-stretch w-full justify-stretch">

        <div
            class="auth-frame fi-simple-main-ctn md:w-1/2 max-w-xl flex-1 bg-white p-6 shadow-xs ring-1 ring-gray-950/5 dark:bg-gray-900 md:fixed md:bottom-0 top-0 flex justify-center items-center z-50"
        >
            <main
                @class([
                    'auth-main w-full outline-none sm:rounded-xl md:max-w-lg p-2 md:p-8',
                    match ($maxWidth ??= (filament()->getSimplePageMaxContentWidth() ?? Width::Large)) {
                        Width::ExtraSmall, 'xs' => 'max-w-xs',
                        Width::Small, 'sm' => 'max-w-sm',
                        Width::Medium, 'md' => 'max-w-md',
                        Width::Large, 'lg' => 'max-w-lg',
                        Width::ExtraLarge, 'xl' => 'max-w-xl',
                        Width::TwoExtraLarge, '2xl' => 'max-w-2xl',
                        Width::ThreeExtraLarge, '3xl' => 'max-w-3xl',
                        Width::FourExtraLarge, '4xl' => 'max-w-4xl',
                        Width::FiveExtraLarge, '5xl' => 'max-w-5xl',
                        Width::SixExtraLarge, '6xl' => 'max-w-6xl',
                        Width::SevenExtraLarge, '7xl' => 'max-w-7xl',
                        Width::Full, 'full' => 'max-w-full',
                        Width::MinContent, 'min' => 'max-w-min',
                        Width::MaxContent, 'max' => 'max-w-max',
                        Width::FitContent, 'fit' => 'max-w-fit',
                        Width::Prose, 'prose' => 'max-w-prose',
                        Width::ScreenSmall, 'screen-sm' => 'max-w-(--breakpoint-sm)',
                        Width::ScreenMedium, 'screen-md' => 'max-w-(--breakpoint-md)',
                        Width::ScreenLarge, 'screen-lg' => 'max-w-(--breakpoint-lg)',
                        Width::ScreenExtraLarge, 'screen-xl' => 'max-w-(--breakpoint-xl)',
                        Width::ScreenTwoExtraLarge, 'screen-2xl' => 'max-w-(--breakpoint-2xl)',
                        default => $maxWidth,
                    },
                ])
            >
                <div class="p-0 md:p-8">
                    {{ $slot }}
                </div>

            </main>
        </div>

        <div class="auth-bg hidden md:block fixed inset-0 z-10 bg-right bg-no-repeat bg-w bg-cover" style="background-image: url('/images/auth-bg.jpg')">
        </div>

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::FOOTER, scopes: $livewire->getRenderHookScopes()) }}
    </div>
</x-filament-panels::layout.base>
