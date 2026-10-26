@props(['label', 'description' => null])
<div {{ $attributes->class(['wms-info-popover']) }}
    x-data="{
        open: false,
        place() {
            const anchor = this.$refs.trigger.getBoundingClientRect();
            const panel = this.$refs.panel;
            const width = panel.offsetWidth;
            const height = panel.offsetHeight;
            const left = Math.max(12, Math.min(anchor.right - width, document.documentElement.clientWidth - width - 12));
            const below = anchor.bottom + 8;
            const top = below + height <= window.innerHeight - 12 ? below : Math.max(12, anchor.top - height - 8);
            panel.style.left = left + 'px';
            panel.style.top = top + 'px';
        }
    }"
    x-id="['wms-info']"
    @resize.window="if (open) place()"
    @scroll.window.capture="if (open) place()"
    @keydown.escape.window.capture="if (open) { $event.stopImmediatePropagation(); $event.preventDefault(); $refs.panel.hidePopover(); $refs.trigger.focus(); }">
    <button type="button" class="wms-info-trigger" x-ref="trigger"
        aria-label="{{ $label }}" :aria-controls="$id('wms-info')" :aria-expanded="open.toString()"
        :popovertarget="$id('wms-info')">
        <x-heroicon-o-information-circle />
    </button>
    <div class="wms-info-popover-panel" role="note" aria-label="{{ $label }}"
        popover="auto" x-ref="panel" :id="$id('wms-info')"
        @toggle="open = $event.newState === 'open'; if (open) $nextTick(() => place())">
        @if($description !== null)<p>{{ $description }}</p>@else{{ $slot }}@endif
    </div>
</div>
