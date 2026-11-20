{{-- Scalar cells only. Keep Filament's formatters, placeholder and typography. --}}
@php
    $state = $getState();
    $formattedState = filled($state) ? $formatState($state) : null;
    $isIdentifier = in_array($getName(), ['order_no', 'cage_code'], true);
@endphp
<div {{ $attributes->merge($getExtraAttributes(), escape: false)->class(['fi-ta-text grid w-full gap-y-1 px-3 py-4']) }}>
    @if (filled($formattedState))
        <div class="flex"><div class="flex max-w-max"><div class="fi-ta-text-item inline-flex items-center gap-1.5">
            <span @class(['fi-ta-text-item-label text-sm leading-6 text-gray-950 dark:text-white', 'font-bold font-mono' => $isIdentifier])>{{ $formattedState }}</span>
        </div></div></div>
    @else
        <div class="fi-ta-placeholder text-sm leading-6 text-gray-400 dark:text-gray-500">{{ $getPlaceholder() }}</div>
    @endif
</div>
