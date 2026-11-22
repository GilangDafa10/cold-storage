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
for (const status of [401, 403, 404, 422]) {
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
    test(`gateway failure ${status} on a read never shows a global notice or reappears on navigation`, () => {
        const f = fixture(); installSessionRecovery(f.win);
        assert.equal(f.fail(status), 1);
        assert.equal(f.unavailable.hidden, true);
        assert.equal(f.banner().hidden, true);
        f.emit('livewire:navigated');
        assert.equal(f.unavailable.hidden, true);
        assert.equal(f.banner().hidden, true);
    });
}

function actionFixture() {
    const f = fixture();
    const notices = [];
    const anchor = { isConnected: true, insertAdjacentElement(position, notice) {
        assert.ok(['beforebegin', 'afterend'].includes(position)); notice.position = position; notice.owner = root; notices.push(notice);
    } };
    const button = { closest(selector) { return selector === 'button' ? this : anchor; } };
    const form = { getAttribute() { return 'save'; }, querySelector() { return button; } };
    const root = { closest() { return this.users ? this : null; }, querySelector() { return anchor; }, getAttribute() { return 'form-one'; }, contains(element) { return element === button || element?.owner === root; }, querySelectorAll() { return [form]; } };
    f.win.document.activeElement = button;
    f.win.document.querySelectorAll = () => [root];
    f.win.document.createElement = () => ({ setAttribute(name, value) { this[name] = value; }, remove() { this.removed = true; } });
    installSessionRecovery(f.win);
    return { ...f, notices, anchor, root, visible: () => notices.filter(n => !n.removed), request(method = 'save') {
        const callbacks = {};
        f.hooks[0]({ payload: JSON.stringify({ components: [{ snapshot: JSON.stringify({ memo: { id: 'form-one' } }), calls: [{ method, params: method === 'mountTableAction' ? ['edit', '3'] : [] }] }] }),
            fail(fn) { callbacks.fail = fn; }, succeed(fn) { callbacks.succeed = fn; } });
        return { fail(status = 503) { let prevented = false; callbacks.fail({ status, preventDefault() { prevented = true; } }); assert.equal(prevented, true); }, succeed() { callbacks.succeed(); } };
    } };
}
for (const method of ['save', 'move', 'callMountedAction', 'callMountedTableAction', 'callMountedFormComponentAction']) {
    test(`failed ${method} shows one inline uncertain-result message without replaying`, () => {
        const f = actionFixture(); f.request(method).fail();
        assert.equal(f.visible().length, 1);
        assert.equal(f.visible()[0].role, 'alert');
        assert.match(f.visible()[0].textContent, /Hasil belum terkonfirmasi/);
        assert.equal(f.unavailable.hidden, true);
        f.emit('livewire:navigated');
        assert.equal(f.visible().length, 0);
        f.emit('livewire:navigated');
        assert.equal(f.visible().length, 0);
    });
}
test('filter/search updates remain quiet and cannot clear uncertainty about a save', () => {
    const f = actionFixture(); f.request().fail();
    for (const method of ['findCage', 'selectOrderStatus', 'getFormSelectOptions']) {
        const read = f.request(method); read.fail(); read.succeed();
        assert.equal(f.visible().length, 1);
    }
    f.request().succeed();
    assert.equal(f.visible().length, 0);
});
test('late failures from an earlier action do not overwrite a newer action result', () => {
    const f = actionFixture(); const earlier = f.request(); f.request().succeed(); earlier.fail();
    assert.equal(f.visible().length, 0);
});
test('a failed action from a removed page never inserts a notice in the next page', () => {
    const f = actionFixture(); const pending = f.request(); f.anchor.isConnected = false; f.emit('livewire:navigated'); pending.fail();
    assert.equal(f.visible().length, 0);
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


test('500 on a read shows one safe notice, preserves the page, and never renders server HTML', () => {
    const f = fixture(); const state = installSessionRecovery(f.win);
    assert.equal(f.fail(500), 1);
    assert.equal(state.mode, 'server');
    assert.equal(f.banner().hidden, false);
    assert.equal(f.fail(500), 1);
    assert.equal(state.expired, false);
    f.emit('livewire:navigated');
    assert.equal(f.banner().hidden, true);
});
for (const method of ['save', 'scan', 'callMountedAction']) {
    test(`500 during ${method} reports uncertain result inline without replay or popup`, () => {
        const f = actionFixture(); f.request(method).fail(500);
        assert.equal(f.visible().length, 1);
        assert.match(f.visible()[0].textContent, /Hasil belum terkonfirmasi/);
        assert.equal(f.banner().hidden, true);
        f.request('getFormSelectOptions').succeed();
        assert.equal(f.visible().length, 1);
        f.request(method).succeed();
        assert.equal(f.visible().length, 0);
    });
}
test('500 from an old or removed action cannot show a notice on another page', () => {
    const f = actionFixture(); const old = f.request();
    f.anchor.isConnected = false; f.emit('livewire:navigated'); old.fail(500);
    assert.equal(f.visible().length, 0);
    assert.equal(f.banner().hidden, true);
});

import { installMasterDataFeedback } from '../../resources/js/session-recovery.js';
function masterFixture() {
    const hooks = new Map(), listeners = new Map(), notices = [], replays = [];
    const table = { inert: false };
    const root = { isConnected: true, closest() { return this.master ? root : null; }, master: true,
        querySelectorAll(selector) { return selector === '.fi-modal-window' ? [] : [table]; },
        querySelector() { return root; }, prepend(notice) { notices.push(notice); } };
    const win = { document: { addEventListener(name, fn) { listeners.set(name, fn); }, createElement(tag) {
        return { tag, children: [], append(el) { this.children.push(el); }, setAttribute(name, value) { this[name] = value; },
            addEventListener(name, fn) { this[name] = fn; }, remove() { this.removed = true; } };
    } }, requestAnimationFrame(fn) { fn(); }, Livewire: { hook(name, fn) { hooks.set(name, fn); } } };
    const component = { id: 'master', el: root, $wire: { $set(...args) { replays.push(['set', ...args]); }, $call(...args) { replays.push(['call', ...args]); }, $commit() { replays.push(['commit']); } } };
    installMasterDataFeedback(win);
    return { root, table, notices, replays, win, visible: () => notices.filter(n => !n.removed), navigate() { listeners.get('livewire:navigated')(); },
        commit(updates = {}, calls = []) { const callbacks = {}; hooks.get('commit')({ component, commit: { updates, calls }, succeed(fn) { callbacks.succeed = fn; }, fail(fn) { callbacks.fail = fn; } }); return callbacks; } };
}
test('failed Master Data read blocks stale results and retries only its read on user click', () => {
    const f = masterFixture(), request = f.commit({ tableSearch: 'SKU' }, [{ method: 'gotoPage', params: [2] }]);
    request.fail();
    assert.equal(f.visible().length, 1); assert.equal(f.table.inert, true); assert.equal(f.replays.length, 0);
    f.visible()[0].children.find(el => el.tag === 'button').click();
    assert.deepEqual(f.replays, [['set', 'tableSearch', 'SKU', false], ['call', 'gotoPage', 2]]);
    f.commit({ tableSearch: 'SKU' }, [{ method: 'gotoPage', params: [2] }]).succeed();
    assert.equal(f.visible().length, 0); assert.equal(f.table.inert, false);
});
test('failed Master Data save retains uncertain result through unrelated option reads and never offers replay', () => {
    const f = masterFixture(); f.commit({}, [{ method: 'callMountedTableAction', params: [] }]).fail();
    assert.equal(f.visible()[0].children.filter(el => el.tag === 'button').length, 0);
    assert.match(f.visible()[0].children[0].textContent, /Hasil belum terkonfirmasi/);
    assert.deepEqual(f.commit({}, [{ method: 'getFormSelectOptions', params: [] }]), {});
    assert.deepEqual(f.commit({ tableSearch: 'SKU' }), {});
    assert.equal(f.visible().length, 1); assert.equal(f.replays.length, 0);
    f.navigate(); assert.equal(f.visible().length, 0);
});
test('late failure and removed Master Data component cannot overwrite a successful newer read', () => {
    const f = masterFixture(), old = f.commit({ tableSearch: 'old' });
    f.commit({ tableSearch: 'new' }).succeed(); old.fail(); assert.equal(f.visible().length, 0);
    const gone = f.commit({ tableSearch: 'gone' }); f.root.isConnected = false; gone.fail(); assert.equal(f.visible().length, 0);
});
test('Users and other pages do not receive Master Data feedback', () => {
    const f = masterFixture(); f.root.master = false;
    assert.deepEqual(f.commit({ tableSearch: 'SKU' }), {}); assert.equal(f.visible().length, 0);
});

for(const status of [0,500,503]) test(`Users edit opening failure ${status} stays visible and can be retried without replaying a save`,()=>{
 const f=actionFixture();f.root.users=true;f.request('mountTableAction').fail(status);
 assert.equal(f.visible().length,1);assert.equal(f.visible()[0].position,'beforebegin');assert.match(f.visible()[0].textContent,/Form Edit User belum berhasil dimuat/);
 f.request('mountTableAction').succeed();assert.equal(f.visible().length,0);
});
