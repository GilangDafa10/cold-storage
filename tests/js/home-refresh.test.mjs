import test from 'node:test';
import assert from 'node:assert/strict';
import { installHomeRefresh } from '../../resources/js/home-refresh.js';

function fixture() {
    const docEvents = {}, events = {}, calls = [], hooks = {};
    const notice = { hidden: true }, message = {}, time = {};
    const button = { disabled: false, closest: () => button };
    const elements = ['$refresh', 'refreshSnapshot'].map((method, i) => ({
        dataset: { homeRefresh: method, homeUpdatedAt: '2026-11-20T09:00:00+07:00' },
        getAttribute: () => String(i),
    }));
    const nodes = {
        '[data-home-refresh-notice]': notice, '[data-home-refresh-message]': message,
        '[data-home-refresh-time]': time, '[data-home-refresh-retry]': button,
    };
    let root = { querySelectorAll: () => elements, querySelector: s => nodes[s], contains: e => e === button };
    const win = {
        navigator: { onLine: true },
        document: { querySelector: () => root, addEventListener: (n, fn) => docEvents[n] = fn },
        addEventListener: (n, fn) => events[n] = fn,
        Livewire: { hook: (n, fn) => hooks[n] = fn, find: id => ({ $call: method => calls.push([id, method]) }) },
    };
    const state = installHomeRefresh(win);
    const request = (ids = ['0'], asString = false) => {
        let success, failure;
        const payload = { components: ids.map(id => ({ snapshot: JSON.stringify({ memo: { id } }) })) };
        hooks.request({ payload: asString ? JSON.stringify(payload) : payload, succeed: fn => success = fn, fail: fn => failure = fn });
        return {
            success: () => success?.(),
            fail: (status = 503) => { let prevented = false; failure?.({status, preventDefault: () => prevented = true}); return prevented; },
        };
    };
    return { win, state, notice, message, time, button, calls, request, events,
        retry: () => docEvents.click({ target: button }),
        navigateAway: () => { root = null; docEvents['livewire:navigated'](); },
        elements,
    };
}

test('Home failure displays last success, retries only failed read methods, and clears after recovery', () => {
    const f = fixture();
    assert.equal(f.request(['0', '1'], true).fail(), true);
    assert.equal(f.notice.hidden, false);
    assert.match(f.message.textContent, /gagal diperbarui/);
    assert.match(f.time.textContent, /09.00.00 WIB/);
    f.retry();
    assert.deepEqual(f.calls, [['0', '$refresh'], ['1', 'refreshSnapshot']]);
    f.request(['0']).success();
    assert.equal(f.notice.hidden, false, 'Other widget failure stays visible');
    f.request(['1']).success();
    assert.equal(f.notice.hidden, true);
});

test('Unrelated requests and authorization failures preserve normal handling', () => {
    const f = fixture();
    assert.equal(f.request(['not-home']).fail(), false);
    assert.equal(f.notice.hidden, true);
    assert.equal(f.request().fail(419), false);
    assert.equal(f.notice.hidden, false);
});

test('Offline and online transitions do not claim data is refreshed until successful response', () => {
    const f = fixture();
    f.win.navigator.onLine = false;
    f.events.offline();
    assert.match(f.message.textContent, /Koneksi terputus/);
    assert.equal(f.button.disabled, true);
    f.retry();
    assert.deepEqual(f.calls, []);
    f.win.navigator.onLine = true;
    f.events.online();
    assert.equal(f.notice.hidden, false);
    assert.equal(f.button.disabled, false);
    f.request(['0', '1']).success();
    assert.equal(f.notice.hidden, true);
});

test('Older requests cannot overwrite a newer result and pending failures cannot retry', () => {
    const f = fixture();
    const old = f.request();
    const current = f.request();
    current.success(); old.fail();
    assert.equal(f.notice.hidden, true);
    f.request().fail();
    const retry = f.request();
    assert.equal(f.button.disabled, true);
    f.retry();
    assert.deepEqual(f.calls, []);
    retry.success();
    assert.equal(f.notice.hidden, true);
});

test('Navigation discards stale callbacks and module registration is idempotent', () => {
    const f = fixture();
    assert.equal(installHomeRefresh(f.win), f.state);
    const pending = f.request();
    f.navigateAway();
    pending.fail();
    assert.equal(f.state.widgets.size, 0);
    assert.equal(f.notice.hidden, true);
});

test('Retry refuses non-allowlisted business actions', () => {
    const f = fixture();
    f.elements[0].dataset.homeRefresh = 'acknowledgeReview';
    f.request().fail();
    f.retry();
    assert.deepEqual(f.calls, []);
});
