{{-- Shared page hierarchy follows the approved prototype; actions remain native Filament. --}}
@props(['actions' => [], 'breadcrumbs' => [], 'heading', 'subheading' => null])
@php
    $resource = method_exists($this, 'getResource') ? $this::getResource() : null;
    $groupLabel = $resource ? $resource::getNavigationGroup() : $this::getNavigationGroup();
    $group = collect(filament()->getNavigation())->first(fn ($group) => $group->getLabel() === $groupLabel);
    $groupUrl = collect($group?->getItems() ?? [])->first()?->getUrl();
    $breadcrumbs = auth()->user()?->role?->canAccessBackOffice() ? [filament()->getUrl() => 'Home'] : [];
    if ($groupLabel && $groupLabel !== strip_tags((string) $heading) && $groupUrl) {
        $breadcrumbs[$groupUrl] = $groupLabel;
    }
    $breadcrumbs[] = $heading;
@endphp
<header {{ $attributes->class(['fi-header kent-page-heading']) }}>
    <div class="kent-page-heading-copy">
        <x-filament::breadcrumbs :breadcrumbs="$breadcrumbs" class="kent-page-breadcrumbs" />
        <h1 class="fi-header-heading">{{ $heading }}</h1>
        @if ($subheading)<p class="fi-header-subheading">{{ $subheading }}</p>@endif
    </div>
    <div class="kent-page-actions">
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE, scopes: $this->getRenderHookScopes()) }}
        @if ($actions)<x-filament::actions :actions="$actions" />@endif
        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</header>
