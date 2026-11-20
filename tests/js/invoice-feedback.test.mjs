import test from 'node:test';
import assert from 'node:assert/strict';
import { installInvoiceFeedback } from '../../resources/js/invoice-feedback.js';

function fixture() {
    const events = {}, hooks = {}, calls = [];
    const notice = { hidden: true }, time = { textContent: 'Diperbarui 09:00 WIB' };
    const button = { disabled: false, closest: () => button };
    const result = { inert: false, setAttribute() {} };
    const root = { dataset: {}, contains: node => [button, child].includes(node),
        querySelector: selector => ({ '[data-invoice-read-error]': notice, '[data-invoice-retry]': button, '[data-invoice-updated]': time })[selector],
        querySelectorAll: () => [result], setAttribute() {},
    };
    const parent = { contains: node => node === root }, child = { contains: () => false };
    const components = Object.fromEntries([['page', parent], ['widget', child]].map(([id, el]) => [id, {
        __instance: { id, el }, $set: (key, value, live) => calls.push(['set', id, key, value, live]),
        $call: (method, ...params) => calls.push(['call', id, method, ...params]), $commit: () => calls.push(['commit', id]),
    }]));
    const win = { navigator: { onLine: true }, requestAnimationFrame: fn => fn(),
        document: { querySelector: () => root, addEventListener: (event, fn) => events[event] = fn },
        addEventListener: (event, fn) => events[event] = fn,
        Livewire: { hook: (event, fn) => hooks[event] = fn, find: id => components[id] },
    };
    const state = installInvoiceFeedback(win);
    function commit(data, id = 'page') {
        let success, failure;
        hooks.commit({ component: components[id].__instance, commit: data, succeed: fn => success = fn, fail: fn => failure = fn });
        return { success: () => success?.(), fail: () => failure?.() };
    }
    return { win, root, state, notice, time, result, button, calls, commit,
        retry: () => events.click({ target: button }),
        requestFailure: (data, status = 503) => {
            let failure, prevented = false;
            hooks.request({ payload: { components: [{ snapshot: JSON.stringify({ memo: { id: 'page' } }), ...data }] }, fail: fn => failure = fn });
            failure?.({ status, preventDefault: () => prevented = true });
            return prevented;
        },
    };
}

test('Failed filter updates mark old results and retry the exact read before enabling actions', () => {
    const f = fixture(), payload = { updates: { tableSearch: 'A-0003' }, calls: [] };
    const request = f.commit(payload);
    assert.equal(f.root.dataset.readState, 'loading');
    assert.equal(f.result.inert, true);
    request.fail();
    assert.equal(f.notice.hidden, false);
    assert.equal(f.time.textContent, 'Diperbarui 09:00 WIB');
    f.retry();
    assert.deepEqual(f.calls, [['set', 'page', 'tableSearch', 'A-0003', false], ['commit', 'page']]);
    f.commit(payload).success();
    assert.equal(f.notice.hidden, true);
    assert.equal(f.result.inert, false);
    assert.match(f.time.textContent, /Diperbarui/);
});

test('Failures from the detail component remain visible until it recovers', () => {
    const f = fixture();
    f.commit({ calls: [{ method: 'openCustomerPreview', params: [] }] }, 'widget').fail();
    f.commit({ updates: { 'previewStatus': 'ready' }, calls: [] }).success();
    assert.equal(f.notice.hidden, false);
    f.retry();
    assert.deepEqual(f.calls, [['call', 'widget', 'openCustomerPreview']]);
    f.commit({ calls: [{ method: 'openCustomerPreview', params: [] }] }, 'widget').success();
    assert.equal(f.notice.hidden, true);
});

test('Exports and business actions are never captured or replayed', () => {
    const f = fixture(), payload = { calls: [{ method: 'mountTableAction', params: ['export'] }] };
    f.commit(payload).fail();
    f.retry();
    assert.equal(f.calls.length, 0);
    assert.equal(f.requestFailure(payload), false);
});

test('Read feedback handles gateway and network failures while retaining session handling', () => {
    const f = fixture(), payload = { updates: { bulan: '2026-10-01' }, calls: [] };
    for (const status of [0, 500, 502, 503, 504]) assert.equal(f.requestFailure(payload, status), true);
    for (const status of [401, 403, 419]) assert.equal(f.requestFailure(payload, status), false);
});

test('An older response cannot clear a newer failed read', () => {
    const f = fixture(), payload = { calls: [{ method: '$refresh', params: [] }] };
    const older = f.commit(payload), newer = f.commit(payload);
    newer.fail(); older.success();
    assert.equal(f.notice.hidden, false);
    assert.equal(f.result.inert, true);
});

 test('Invoice writes and action forms never enter read retry', () => {
    for (const method of ['callMountedAction','callMountedTableAction','generateDraft','prepareMonthly','issueMonthly','deleteConfirmedCharge','mountAction','mountTableAction']) {
        const f=fixture(), payload={calls:[{method,params:[]}]}; f.commit(payload).fail();f.retry();assert.deepEqual(f.calls,[]);assert.equal(f.requestFailure(payload),false);
    }
    const f=fixture();f.commit({updates:{'mountedActionsData.0.diskon':123},calls:[]}).fail();f.retry();assert.deepEqual(f.calls,[]);
});
