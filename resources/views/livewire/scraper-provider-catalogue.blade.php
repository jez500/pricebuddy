{{--
    The "Add provider" catalogue. Search and the kind chips filter the list in the
    browser, from the data attributes of each row.
--}}
<div
    class="pb-catalogue"
    x-data="{
        search: '',
        filter: 'all',
        matches(row) {
            const kindMatches = this.filter === 'all'
                || row.dataset.kind === this.filter
                || (this.filter === 'free' && row.dataset.free === '1')

            return kindMatches && row.dataset.search.includes(this.search.trim().toLowerCase())
        },
        get hasMatches() {
            return [...this.$refs.list.children].some((row) => this.matches(row))
        },
    }"
>
    <div class="pb-catalogue__head">
        <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
            <x-filament::input
                type="search"
                x-model="search"
                x-on:keydown.enter.prevent
                :placeholder="__('Search providers')"
                :aria-label="__('Search providers')"
            />
        </x-filament::input.wrapper>

        <div class="pb-catalogue__chips" role="group" aria-label="{{ __('Filter by kind') }}">
            @foreach ($filters as $chip)
                <button
                    type="button"
                    class="pb-catalogue__chip"
                    x-on:click="filter = @js($chip['key'])"
                    x-bind:aria-pressed="filter === @js($chip['key']) ? 'true' : 'false'"
                    aria-pressed="{{ $chip['key'] === 'all' ? 'true' : 'false' }}"
                >
                    {{ $chip['label'] }}
                    <span class="pb-catalogue__count">{{ $chip['count'] }}</span>
                </button>
            @endforeach
        </div>
    </div>

    <div class="pb-catalogue__list" x-ref="list">
        @foreach ($types as $type)
            <div
                class="pb-catalogue__row"
                wire:key="catalogue-{{ $type['key'] }}"
                data-kind="{{ $type['kind'] }}"
                data-free="{{ $type['free'] ? '1' : '0' }}"
                data-search="{{ $type['search'] }}"
                x-show="matches($el)"
            >
                <span class="pb-providers__tile" style="background-color: {{ $type['colour'] }}" aria-hidden="true">{{ $type['monogram'] }}</span>
                <div class="pb-catalogue__main">
                    <div class="pb-providers__name">{{ $type['label'] }}</div>
                    <div class="pb-providers__line">{{ $type['description'] }}</div>
                    <div class="pb-catalogue__pills">
                        @foreach ($type['pills'] as $pill)
                            <span class="pb-pill pb-pill--fair">{{ $pill }}</span>
                        @endforeach
                    </div>
                </div>
                <div class="pb-catalogue__end">
                    @if ($type['added'] > 0)
                        <span class="pb-providers__use">{{ trans_choice(':count added|:count added', $type['added'], ['count' => $type['added']]) }}</span>
                    @endif
                    <button
                        type="button"
                        class="pb-btn-neutral"
                        aria-label="{{ __('Add :name', ['name' => $type['label']]) }}"
                        wire:click="replaceMountedAction('create', { type: '{{ $type['key'] }}' })"
                    >
                        {{ __('Add') }}
                    </button>
                </div>
            </div>
        @endforeach
    </div>

    <p class="pb-panel__empty" x-show="! hasMatches" x-cloak>{{ __('No providers match your search.') }}</p>
</div>
