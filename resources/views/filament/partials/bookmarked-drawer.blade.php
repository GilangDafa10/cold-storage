<div
    x-data
    x-init="
        const showDrawer = () => {
            if (! $el.isConnected) return;
            const modal = document.querySelector('[data-fi-modal-id=' + CSS.escape(@js($modalId)) + ']');
            // Table modals initialize after Filament's lazy Alpine component.
            if (! modal?._x_dataStack) {
                requestAnimationFrame(showDrawer);
                return;
            }
            $nextTick(() => $dispatch('open-modal', { id: @js($modalId) }));
        };
        showDrawer();
    "
    wire:ignore
></div>
