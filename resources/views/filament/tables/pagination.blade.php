@php
    $currentPage = $paginator->currentPage();
    $lastPage = $paginator->lastPage();
    $pageName = $paginator->getPageName();
    // Keep the first, last and adjacent pages visible without a long strip.
    $visiblePages = collect([1, $currentPage - 1, $currentPage, $currentPage + 1, $lastPage])
        ->filter(fn ($page) => $page >= 1 && $page <= $lastPage)
        ->unique()->sort()->values();
    $previousVisiblePage = null;
@endphp

<nav
    aria-label="{{ __('filament::components/pagination.label') }}"
    {{ $attributes->class(['fi-pagination kent-table-pagination']) }}
>
    <div class="kent-table-pagination-summary">
        @if (count($pageOptions) > 1)
            <label class="kent-table-page-size">
                <span class="sr-only">{{ __('filament::components/pagination.fields.records_per_page.label') }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select :wire:model.live="$currentPageOptionProperty">
                        @foreach ($pageOptions as $option)
                            <option value="{{ $option }}">
                                {{ $option === 'all' ? __('filament::components/pagination.fields.records_per_page.options.all') : $option }}
                            </option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        @endif

        <span class="kent-table-page-overview" aria-live="polite" aria-atomic="true">
            <strong>{{ \Illuminate\Support\Number::format($paginator->firstItem() ?? 0) }}–{{ \Illuminate\Support\Number::format($paginator->lastItem() ?? 0) }}</strong>
            dari {{ \Illuminate\Support\Number::format($paginator->total()) }}
        </span>
    </div>

    @if ($paginator->hasPages())
        <ol class="kent-table-page-items">
            <x-filament::pagination.item
                :disabled="$paginator->onFirstPage()"
                :aria-label="__('filament::components/pagination.actions.previous.label')"
                :icon="$isRtl ? 'heroicon-m-chevron-right' : 'heroicon-m-chevron-left'"
                rel="prev"
                :wire:click="'previousPage(\'' . $pageName . '\')'"
                :wire:key="$this->getId() . '.table-pagination.' . $pageName . '.previous'"
            />

            @foreach ($visiblePages as $page)
                @if (($previousVisiblePage !== null) && ($page - $previousVisiblePage > 1))
                    <li class="kent-table-page-gap" aria-hidden="true">…</li>
                @endif

                <x-filament::pagination.item
                    :active="$page === $currentPage"
                    :aria-current="$page === $currentPage ? 'page' : null"
                    :aria-label="trans_choice('filament::components/pagination.actions.go_to_page.label', $page, ['page' => $page])"
                    :label="$page"
                    :wire:click="'gotoPage(' . $page . ', \'' . $pageName . '\')'"
                    :wire:key="$this->getId() . '.table-pagination.' . $pageName . '.' . $page"
                />

                @php $previousVisiblePage = $page; @endphp
            @endforeach

            <x-filament::pagination.item
                :disabled="! $paginator->hasMorePages()"
                :aria-label="__('filament::components/pagination.actions.next.label')"
                :icon="$isRtl ? 'heroicon-m-chevron-left' : 'heroicon-m-chevron-right'"
                rel="next"
                :wire:click="'nextPage(\'' . $pageName . '\')'"
                :wire:key="$this->getId() . '.table-pagination.' . $pageName . '.next'"
            />
        </ol>
    @endif
</nav>
