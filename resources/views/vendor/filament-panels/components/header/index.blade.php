{{-- Shared page hierarchy follows the approved prototype; actions remain native Filament. --}}
@props(['actions' => [], 'breadcrumbs' => [], 'heading', 'subheading' => null])
<header {{ $attributes->class(['fi-header kent-page-heading']) }}>
    <div class="kent-page-heading-copy">
        <h1 class="fi-header-heading">{{ $heading }}</h1>
        @if ($subheading)<p class="fi-header-subheading">{{ $subheading }}</p>@endif
    </div>
    <div class="kent-page-actions">
        {{ $extraActions ?? '' }}
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE, scopes: $this->getRenderHookScopes()) }}
        @if ($actions)<x-filament::actions :actions="$actions" />@endif
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</header>
