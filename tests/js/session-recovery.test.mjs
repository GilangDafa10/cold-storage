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

function recoveryFixture(fetcher) {
    const f = fixture();
    const meta = { value: 'stale', setAttribute(name, value) { assert.equal(name, 'content'); this.value = value; } };
    const script = { value: 'stale', setAttribute(name, value) { assert.equal(name, 'data-csrf'); this.value = value; } };
    f.banner().dataset = { sessionUser: '12', sessionCheckUrl: '/cold-storage/session-status' };
    f.win.document.querySelector = (selector) => selector === 'meta[name="csrf-token"]' ? meta : null;
    f.win.document.querySelectorAll = () => [script];
    f.win.livewireScriptConfig = { csrf: 'stale' };
    const windowListeners = new Map();
    f.win.addEventListener = (name, handler) => windowListeners.set(name, handler);
    const calls = [];
    f.win.fetch = (url, options) => {
        calls.push({ url, options });
        assert.equal(url, '/cold-storage/session-status');
        assert.equal(options.method, 'GET');
        assert.equal(options.credentials, 'same-origin');
        assert.equal(options.cache, 'no-store');
        return fetcher();
    };
    return { ...f, calls, meta, script, focus: () => windowListeners.get('focus')() };
}
const activeSession = (id = 12) => ({ ok: true, status: 200, async json() { return { authenticated: true, user_id: id, csrf_token: 'fresh-token' }; } });

test('stale token with same active account refreshes token without replay or reload', async () => {
    const f = recoveryFixture(async () => activeSession());
    const state = installSessionRecovery(f.win);
    assert.equal(f.fail(419), 1);
    await state.pending;
    assert.equal(state.mode, 'recovered');
    assert.equal(state.expired, false);
    assert.equal(f.meta.value, 'fresh-token');
    assert.equal(f.script.value, 'fresh-token');
    assert.equal(f.win.livewireScriptConfig.csrf, 'fresh-token');
    assert.equal(f.calls.length, 1);
    f.hooks[0]({ fail() {}, succeed(callback) { callback(); } });
    assert.equal(f.banner().hidden, true);
});
test('different login account never updates token or replays the old form', async () => {
    const f = recoveryFixture(async () => activeSession(99));
    const state = installSessionRecovery(f.win); f.fail(419); await state.pending;
    assert.equal(state.mode, 'changed');
    assert.equal(f.meta.value, 'stale');
    assert.equal(f.script.value, 'stale');
    f.focus(); assert.equal(f.calls.length, 1);
});
test('guest session offers login and rechecks on return from login tab', async () => {
    let loggedIn = false;
    const f = recoveryFixture(async () => loggedIn ? activeSession() : { ok: false, status: 401 });
    const state = installSessionRecovery(f.win); f.fail(419); await state.pending;
    assert.equal(state.mode, 'expired'); assert.equal(state.expired, true);
    loggedIn = true; f.focus(); await state.pending;
    assert.equal(state.mode, 'recovered'); assert.equal(f.calls.length, 2);
});
test('concurrent failures share one read-only session inspection', async () => {
    let resolve;
    const f = recoveryFixture(() => new Promise((r) => { resolve = r; }));
    const state = installSessionRecovery(f.win);
    f.fail(419); f.fail(419); f.focus();
    assert.equal(f.calls.length, 1);
    resolve(activeSession()); await state.pending;
    assert.equal(state.mode, 'recovered');
});
test('network or invalid session response does not claim the account is logged out', async () => {
    for (const fetcher of [async () => { throw new Error('offline'); }, async () => ({ ok: false, status: 503 }), async () => ({ ok: true, status: 200, json: async () => ({}) })]) {
        const f = recoveryFixture(fetcher);
        const state = installSessionRecovery(f.win); f.fail(419); await state.pending;
        assert.equal(state.mode, 'unverified'); assert.equal(f.meta.value, 'stale');
    }
});

test('server release mismatch requests explicit reload without a false logout or token probe', () => {
    const f = fixture(); const state = installSessionRecovery(f.win);
    f.hooks[0]({
        respond(callback) { callback({ response: { headers: new Map([['X-WMS-Recovery', 'reload']]) } }); },
        fail(callback) { callback({ status: 419, preventDefault() {} }); },
    });
    assert.equal(state.mode, 'updated');
    assert.equal(state.expired, false);
    assert.equal(f.banner().hidden, false);
});
