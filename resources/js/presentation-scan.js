// Shared keyboard-wedge capture used by the presentation mode of barcode-scan-input.
// Hold input notifications briefly so scanner characters cannot reach weight bindings.
export function createPresentationCapture(host, field, emit, {now = () => performance.now(), delay = 50, maxGap = 35, minLength = 4, backgroundTarget, submitOnBlur = true} = {}) {
    let burst = null, timer = null, replaying = false, lastSubmitted = '', barcodeStart = null;
    const abort = new AbortController();
    const stop = () => { clearTimeout(timer); timer = null; };
    const replay = target => {
        replaying = true;
        try { target.dispatchEvent(new Event('input', {bubbles: true})); } finally { replaying = false; }
    };
    const flush = () => {
        stop();
        if (burst?.scanner) {
            burst.target.value = burst.before;
        } else if (burst?.buffered && burst.target !== field() && burst.target.isConnected !== false) {
            // Reassigning even an equal value on type=number can erase the decimal separator mid-entry.
            if (burst.target.value !== burst.pendingValue) burst.target.value = burst.pendingValue;
            replay(burst.target);
        }
        burst = null;
    };
    const submit = value => {
        value = value.trim();
        if (value === lastSubmitted) return;
        lastSubmitted = value;
        emit(value);
    };
    const ready = target => {
        if (target.closest?.('input[type="password"], .fi-modal-open, dialog[open]')) return false;
        if (backgroundTarget) return backgroundTarget(target);
        const input = field();
        return input && !input.disabled && (!input.getClientRects || input.getClientRects().length > 0);
    };
    host.addEventListener('input', event => {
        if (replaying || !ready(event.target)) return;
        if (event.target === field()) {
            // A user can delete a draft restored by Livewire before this capture has seen its code.
            if (event.target.value === '') lastSubmitted = null;
            event.stopImmediatePropagation();
        } else if (burst?.target === event.target) {
            burst.buffered = true;
            burst.pendingValue = event.target.value;
            event.stopImmediatePropagation();
        }
    }, {capture: true, signal: abort.signal});
    host.addEventListener('keydown', event => {
        if (event.key === 'Shift') return;
        if (!ready(event.target) || event.isComposing || event.ctrlKey || event.altKey || event.metaKey || event.repeat) { flush(); return; }
        const scanField = field(), target = event.target, stamp = now();
        // Enter on a numeric entry keeps the typed quantity. Prefixed cage scans still reach the scanner.
        const quantityField = target.hasAttribute?.('data-inbound-weight') || target.hasAttribute?.('data-scan-quantity');
        const typedQuantity = quantityField && /^[+-]?(?:\d+[.,]?\d*|[.,]\d+)$/.test(burst?.text ?? '');
        const fast = burst?.target === target && !typedQuantity && (burst.scanner || (stamp - burst.at <= maxGap && burst.text.length >= minLength));
        if (event.key === 'Enter' && (target === scanField || fast)) {
            event.preventDefault(); event.stopImmediatePropagation(); stop();
            let value = target === scanField ? scanField.value : burst.text;
            if (target === scanField && fast && submitOnBlur) {
                // A pause can split a barcode into several bursts. Read the whole field, excluding
                // an already displayed cage only when the scanner appended to it.
                if (barcodeStart && value.startsWith(barcodeStart) && value.length > barcodeStart.length) {
                    value = value.slice(barcodeStart.length);
                }
                target.value = barcodeStart ?? '';
            } else if (target !== scanField && fast && (burst.buffered || burst.scanner)) {
                target.value = burst.before;
                if (burst.buffered) replay(target);
            }
            barcodeStart = null;
            burst = null; submit(value); return;
        }
        if (event.key.length !== 1) { flush(); return; }
        if (target === scanField && barcodeStart === null) {
            barcodeStart = target.selectionStart === target.selectionEnd ? target.value : '';
        }
        if (!burst || burst.target !== target || (!burst.scanner && stamp - burst.at > maxGap)) {
            flush();
            burst = {target, before: target.value ?? '', text: '', at: stamp, buffered: false};
        }
        // A letter cannot belong to a quantity. Keep the entire prefixed barcode across timing gaps.
        burst.scanner ||= (target.type === 'number' || quantityField) && /[A-Za-z]/.test(event.key);
        if (burst.scanner) event.preventDefault();
        burst.text += event.key; burst.at = stamp;
        stop(); timer = setTimeout(flush, burst.scanner ? 1000 : delay);
    }, {capture: true, signal: abort.signal});
    host.addEventListener('blur', event => {
        flush();
        if (ready(event.target) && event.target === field()) {
            barcodeStart = null;
            if (submitOnBlur) {
                event.stopImmediatePropagation(); submit(event.target.value);
            }
        }
    }, {capture: true, signal: abort.signal});
    return {
        reset(value = '') { stop(); burst = null; barcodeStart = null; lastSubmitted = value; },
        destroy() { stop(); burst = null; abort.abort(); },
    };
}

class PresentationScan extends HTMLElement {
    connectedCallback() {
        if (this.capture) return;
        const host = this.closest('[data-scan-form]');
        if (!host) return;
        this.capture = createPresentationCapture(host, () => host.querySelector('[data-scanner-cage]'), value => {
            host.dispatchEvent(new CustomEvent('presentation-scan', {detail: {value}}));
        });
    }
    reset(value) { this.capture?.reset(value); }
    disconnectedCallback() { this.capture?.destroy(); this.capture = null; }
}
if (!customElements.get('presentation-scan')) customElements.define('presentation-scan', PresentationScan);

class AdminWeighScanner extends HTMLElement {
    connectedCallback() {
        if (this.capture) return;
        this.capture = createPresentationCapture(document, () => null, value => {
            this.capture.reset();
            window.Livewire?.dispatch('scan-weighing-barcode', {value});
        }, {minLength: 1, backgroundTarget: target => {
            // Dedicated scanners and open dialogs keep ownership of every key, including Enter.
            if (target.isContentEditable || target.closest?.('input, textarea, select, [role="textbox"], [role="combobox"]')) return false;
            if (document.querySelector('[data-camera-tile], .fi-modal-open, dialog[open]')) return false;
            const inbound = target.closest?.('inbound-work');
            const field = inbound?.querySelector('presentation-scan') && inbound.querySelector('[data-scanner-cage]');
            return !field || field.disabled || field.getClientRects().length === 0;
        }});
    }

    disconnectedCallback() { this.capture?.destroy(); this.capture = null; }
}
if (!customElements.get('admin-weigh-scanner')) customElements.define('admin-weigh-scanner', AdminWeighScanner);
