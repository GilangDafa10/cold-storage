// Shared keyboard-wedge capture used by the presentation mode of barcode-scan-input.
// Hold input notifications briefly so scanner characters cannot reach weight bindings.
export function createPresentationCapture(host, field, emit, {now = () => performance.now(), delay = 50, maxGap = 35} = {}) {
    let burst = null, timer = null, replaying = false, lastSubmitted = '';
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
            burst.target.value = burst.pendingValue;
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
    const ready = () => {
        const input = field();
        return input && !input.disabled && (!input.getClientRects || input.getClientRects().length > 0);
    };
    host.addEventListener('input', event => {
        if (replaying || !ready()) return;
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
        if (!ready() || event.isComposing || event.ctrlKey || event.altKey || event.metaKey) { flush(); return; }
        const scanField = field(), target = event.target, stamp = now();
        const fast = burst?.target === target && (burst.scanner || (stamp - burst.at <= maxGap && burst.text.length >= 4));
        if (event.key === 'Enter' && (target === scanField || fast)) {
            event.preventDefault(); event.stopImmediatePropagation(); stop();
            const value = fast ? burst.text : scanField.value;
            if (fast) {
                target.value = burst.before;
                if (target !== scanField && burst.buffered) replay(target);
            }
            burst = null; submit(value); return;
        }
        if (event.key.length !== 1) { flush(); return; }
        if (!burst || burst.target !== target || (!burst.scanner && stamp - burst.at > maxGap)) {
            flush();
            burst = {target, before: target.value ?? '', text: '', at: stamp, buffered: false};
        }
        // Letters cannot be a manual decimal weight. Keep slower prefixed scanners safe too.
        burst.scanner ||= target.type === 'number' && /[A-Za-z]/.test(event.key);
        if (burst.scanner) event.preventDefault();
        burst.text += event.key; burst.at = stamp;
        stop(); timer = setTimeout(flush, burst.scanner ? 1000 : delay);
    }, {capture: true, signal: abort.signal});
    host.addEventListener('blur', event => {
        flush();
        if (ready() && event.target === field()) {
            event.stopImmediatePropagation(); submit(event.target.value);
        }
    }, {capture: true, signal: abort.signal});
    return {
        reset() { stop(); burst = null; lastSubmitted = ''; },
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
    reset() { this.capture?.reset(); }
    disconnectedCallback() { this.capture?.destroy(); this.capture = null; }
}
if (!customElements.get('presentation-scan')) customElements.define('presentation-scan', PresentationScan);
