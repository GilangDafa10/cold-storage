import test from 'node:test';
import assert from 'node:assert/strict';
import { installActivityFeedback } from '../../resources/js/activity-feedback.js';

function fixture() {
    const events = {}, hooks = {}, calls = [];
    const notice = { hidden: true }, result = { inert: false, setAttribute() {} };
    const button = { disabled: false, closest: () => button };
    const owner = { contains: node => node === root, getAttribute: () => 'page' };
    const root = { dataset: {}, contains: node => node === button,
        closest: () => owner,
        querySelector: key => ({ '[data-activity-read-error]': notice, '[data-activity-retry]': button })[key],
        querySelectorAll: key => key === '[wire\\:id]' ? [] : [result], setAttribute() {},
    };
    let activeRoot = root;
    const component = { __instance: { id: 'page', el: owner },
        $set: (...args) => calls.push(['set', ...args]),
        $call: (...args) => calls.push(['call', ...args]),
        $commit: () => calls.push(['commit']),
    };
    const win = { navigator: { onLine: true }, requestAnimationFrame: fn => fn(),
        document: { querySelector: () => activeRoot, addEventListener: (name, fn) => events[name] = fn },
        addEventListener: (name, fn) => events[name] = fn,
        Livewire: { hook: (name, fn) => hooks[name] = fn, find: () => component },
    };
    const state = installActivityFeedback(win);
    function commit(data) {
        let success, failure;
        hooks.commit({ component: component.__instance, commit: data, succeed: fn => success = fn, fail: fn => failure = fn });
        return { success: () => success?.(), fail: () => failure?.(), observed: () => Boolean(success && failure) };
    }
    return { win, hooks, state, root, notice, result, button, calls, commit,
        retry: () => events.click({ target: button }),
        remove: () => { activeRoot = null; },
        offline: () => events.offline(), online: () => events.online(),
        failRequest(data, status) {
            let failure, prevented = false;
            hooks.request({ payload: { components: [{ snapshot: JSON.stringify({ memo: { id: 'page' } }), ...data }] }, fail: fn => failure = fn });
            failure?.({ status, preventDefault: () => prevented = true });
            return prevented;
        },
    };
}

test('failed filters retain a clear notice and retry only the exact read', () => {
    const f = fixture(), payload = { updates: { 'tableFilters.role.value': 'admin' }, calls: [] };
    const request = f.commit(payload);
    assert.equal(f.result.inert, true); request.fail();
    assert.equal(f.notice.hidden, false); assert.equal(f.root.dataset.readState, 'failed');
    assert.deepEqual(f.calls, []); f.retry();
    assert.deepEqual(f.calls, [['set', 'tableFilters.role.value', 'admin', false], ['commit']]);
    f.commit(payload).success(); assert.equal(f.notice.hidden, true); assert.equal(f.result.inert, false);
});
for (const method of ['resetActivityFilters', 'applyActivityPeriod', 'gotoPage']) {
    test(`${method} can be retried as a read with original parameters`, () => {
        const f = fixture(), params = method === 'applyActivityPeriod' ? ['custom', '2026-11-01', '2026-11-20'] : method === 'gotoPage' ? [2] : [];
        f.commit({ calls: [{ method, params }] }).fail(); f.retry();
        assert.deepEqual(f.calls, [['call', method, ...params]]);
    });
}
test('late failure cannot overwrite newer successful results', () => {
    const f = fixture(), older = f.commit({ updates: { tableSearch: 'lama' } });
    f.commit({ updates: { tableSearch: 'baru' } }).success(); older.fail();
    assert.equal(f.notice.hidden, true); assert.equal(f.result.inert, false);
});
test('mutation calls and unrelated property changes are never retried', () => {
    const f = fixture();
    assert.equal(f.commit({ calls: [{ method: 'save', params: [] }] }).observed(), false);
    assert.equal(f.commit({ updates: { 'data.password': 'sensitive' } }).observed(), false);
    assert.equal(f.failRequest({ calls: [{ method: 'delete', params: [] }] }, 503), false);
    f.retry(); assert.deepEqual(f.calls, []);
});
for (const status of [0, 500, 502, 503, 504]) test(`activity reads handle ${status} locally`, () => {
    const f = fixture(); assert.equal(f.failRequest({ updates: { tableSearch: 'audit' } }, status), true);
});
test('authentication and authorization failures keep normal handling', () => {
    const f = fixture(); for (const status of [401, 403, 419, 422]) assert.equal(f.failRequest({ calls: [] }, status), false);
});
test('offline keeps old results disabled and waits for explicit retry', () => {
    const f = fixture(); f.win.navigator.onLine = false; f.offline();
    assert.equal(f.result.inert, true); assert.equal(f.button.disabled, true); assert.deepEqual(f.calls, []);
    f.win.navigator.onLine = true; f.online(); assert.equal(f.button.disabled, false); assert.deepEqual(f.calls, []);
    f.retry(); assert.deepEqual(f.calls, [['call', '$refresh']]);
});
test('removed pages ignore late responses and repeated installs share one state', () => {
    const f = fixture(), read = f.commit({ calls: [] });
    assert.equal(installActivityFeedback(f.win), f.state); f.remove(); read.fail();
    assert.equal(f.notice.hidden, true);
});
