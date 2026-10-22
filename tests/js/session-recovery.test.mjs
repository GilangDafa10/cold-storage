import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installSessionRecovery } from '../../resources/js/session-recovery.js';

function fixture(ready = true) {
    const listeners = new Map();
    let banner = { hidden: true, focus() { this.focusCount = (this.focusCount ?? 0) + 1; } };
    const unavailable = { hidden: true };
    const hooks = [];
    const livewire = { hook(name, callback) { assert.equal(name, 'request'); hooks.push(callback); } };
    const win = {
        document: {
            getElementById(id) { if (id === 'wms-request-unavailable') return unavailable; assert.equal(id, 'wms-session-expired'); return banner; },
            addEventListener(name, handler) { listeners.set(name, [...(listeners.get(name) ?? []), handler]); },
        },
        fetch() { assert.fail('No business request may be replayed'); },
        confirm() { assert.fail('No native dialog'); },
        location: { reload() { assert.fail('No automatic reload'); }, assign() { assert.fail('Login requires user action'); } },
        ...(ready ? { Livewire: livewire } : {}),
    };
    return { win, hooks, livewire, listeners, unavailable, banner: () => banner,
        replaceBanner() { banner = { hidden: true, focus() { this.focusCount = (this.focusCount ?? 0) + 1; } }; },
        emit(name) { for (const handler of listeners.get(name) ?? []) handler(); },
        fail(status) {
            let prevented = 0;
            for (const hook of hooks) hook({ fail(handler) { handler({ status, content: '<script>untrusted</script>', preventDefault() { prevented++; } }); } });
            return prevented;
        },
    };
}

test('419 prevents defaults, reveals one message, and never replays requests', () => {
    const f = fixture(); installSessionRecovery(f.win);
    assert.equal(f.fail(419), 1);
    assert.equal(f.banner().hidden, false);
    assert.equal(f.banner().focusCount, 1);
    assert.equal(f.fail(419), 1);
    assert.equal(f.banner().focusCount, 1);
});
test('repeated SPA installs and init events register exactly one hook and listener', () => {
    const f = fixture(); const state = installSessionRecovery(f.win);
    for (let i = 0; i < 10; i++) { assert.equal(installSessionRecovery(f.win), state); f.emit('livewire:init'); f.emit('livewire:navigated'); }
    assert.equal(f.hooks.length, 1);
    assert.equal(f.listeners.get('livewire:navigated').length, 1);
});
test('late Livewire startup is supported', () => {
    const f = fixture(false); installSessionRecovery(f.win);
    assert.equal(f.hooks.length, 0); f.win.Livewire = f.livewire; f.emit('livewire:init');
    assert.equal(f.fail(419), 1);
});
test('replacement SPA body keeps recovery visible without duplicate hooks', () => {
    const f = fixture(); installSessionRecovery(f.win); f.fail(419); f.replaceBanner(); f.emit('livewire:navigated');
    assert.equal(f.banner().hidden, false); assert.equal(f.hooks.length, 1);
});
for (const status of [401, 403, 404, 422, 500]) {
    test(`non-419 status ${status} retains normal failure handling`, () => {
        const f = fixture(); installSessionRecovery(f.win); assert.equal(f.fail(status), 0); assert.equal(f.banner().hidden, true);
    });
}
test('independent tabs maintain their own recovery state', () => {
    const a = fixture(); const b = fixture(); installSessionRecovery(a.win); installSessionRecovery(b.win);
    a.fail(419); assert.equal(a.banner().hidden, false); assert.equal(b.banner().hidden, true);
    b.fail(419); assert.equal(b.banner().hidden, false);
});

for (const status of [502, 503, 504]) {
    test(`temporary gateway failure ${status} shows a safe notice without replaying`, () => {
        const f = fixture(); installSessionRecovery(f.win);
        assert.equal(f.fail(status), 1);
        assert.equal(f.unavailable.hidden, false);
        assert.equal(f.banner().hidden, true);
        f.emit('livewire:navigated');
        assert.equal(f.unavailable.hidden, false);
    });
}

test('a subsequent successful request clears the temporary gateway notice', () => {
    const f = fixture(); installSessionRecovery(f.win); f.fail(502);
    f.hooks[0]({ fail() {}, succeed(callback) { callback(); } });
    assert.equal(f.unavailable.hidden, true);
    f.emit('livewire:navigated');
    assert.equal(f.unavailable.hidden, true);
});
