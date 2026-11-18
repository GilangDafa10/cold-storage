@props(['label', 'description' => null])
<div {{ $attributes->class(['wms-info-popover']) }}
    x-data="{
        open: false,
        hideTimer: null,
        clickOnly() { return this.$el.closest('.fi-modal') !== null; },
        show() {
            clearTimeout(this.hideTimer);
            this.$refs.panel.showPopover();
            this.$nextTick(() => this.place());
        },
        hide() {
            clearTimeout(this.hideTimer);
            this.$refs.panel.hidePopover();
        },
        leave() {
            clearTimeout(this.hideTimer);
            if (!this.$el.contains(document.activeElement)) this.hideTimer = setTimeout(() => this.hide(), 120);
        },
        destroy() { clearTimeout(this.hideTimer); },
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
    @pointerenter="if (!clickOnly() && $event.pointerType !== 'touch') show()"
    @pointerleave="if (!clickOnly() && $event.pointerType !== 'touch') leave()"
    @focusin="if (!clickOnly()) show()"
    @focusout="if (!$el.contains($event.relatedTarget)) hide()"
    @resize.window="if (open) place()"
    @scroll.window.capture="if (open) place()"
    @keydown.escape.window.capture="if (open) { $event.stopImmediatePropagation(); $event.preventDefault(); hide(); }">
    <button type="button" class="wms-info-trigger" x-ref="trigger"
        aria-label="{{ $label }}" :aria-controls="$id('wms-info')" :aria-expanded="open.toString()"
        :aria-describedby="open ? $id('wms-info') : null" @click="clickOnly() && open ? hide() : show()">
        <x-heroicon-o-information-circle />
    </button>
    <div class="wms-info-popover-panel" role="tooltip" aria-label="{{ $label }}"
        popover="auto" x-ref="panel" :id="$id('wms-info')"
        @toggle="open = $event.newState === 'open'; if (open) $nextTick(() => place())">
        @if($description !== null)<p>{{ $description }}</p>@else{{ $slot }}@endif
    </div>
</div>
