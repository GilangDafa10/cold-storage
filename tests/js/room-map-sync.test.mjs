import test from 'node:test';
import assert from 'node:assert/strict';
import { watchRoomMapUpdates } from '../../resources/js/room-map-sync.js';

function fixture(refresh = () => Promise.resolve()) {
    const nodes = Object.fromEntries(['sync', 'sync-status', 'sync-time', 'refresh'].map(name => [name, Object.assign(new EventTarget(), { dataset: {}, hidden: false, disabled: false })]));
    const hooks = []; let cleaned = 0, refreshes = 0;
    const win = { document: new EventTarget(), Livewire: {
        hook(name, callback) { assert.equal(name, 'commit'); hooks.push(callback); return () => { cleaned++; }; },
        find(id) { assert.equal(id, 'map'); return { $refresh() { refreshes++; return refresh(); } }; },
    } };
    const map = { source: { dataset: { refreshedAt: '2026-11-20T10:00:00+07:00' } },
        closest: () => ({ getAttribute: () => 'map' }), querySelector: selector => nodes[selector.slice(10, -1)] };
    // Map the real data attribute selectors without requiring a browser DOM.
    map.querySelector = selector => nodes[selector.replace('[data-map-', '').replace(']', '')];
    const sync = watchRoomMapUpdates(map, win);
    const commit = (id = 'map') => { const callbacks = {}; hooks.at(-1)({ component: { id }, succeed(fn) { callbacks.ok = fn; }, fail(fn) { callbacks.fail = fn; } }); return callbacks; };
    return { nodes, map, win, sync, commit, get cleaned() { return cleaned; }, get refreshes() { return refreshes; } };
}
const tick = () => new Promise(resolve => queueMicrotask(resolve));

test('map refresh failure is local, retains server time and retries only a read once', async () => {
    const f = fixture(); const time = f.nodes['sync-time'].textContent;
    assert.match(time, /10.00.00 WIB/);
    assert.equal(f.commit('another-component').fail, undefined);
    f.commit().fail();
    assert.equal(f.nodes.sync.dataset.stale, 'true');
    assert.equal(f.nodes['sync-status'].textContent, 'Data belum diperbarui');
    assert.equal(f.nodes['sync-time'].textContent, time);
    assert.equal(f.refreshes, 0);
    f.nodes.refresh.dispatchEvent(new Event('click')); f.nodes.refresh.dispatchEvent(new Event('click'));
    assert.equal(f.refreshes, 1); assert.equal(f.nodes.refresh.disabled, true);
    const retry = f.commit(); f.map.source.dataset.refreshedAt = '2026-11-20T10:00:30+07:00'; retry.ok(); await tick();
    assert.equal(f.nodes.sync.dataset.stale, 'false'); assert.equal(f.nodes.refresh.hidden, true);
    assert.match(f.nodes['sync-time'].textContent, /10.00.30 WIB/);
    f.sync.dispose(); assert.equal(f.cleaned, 1);
});

test('old failures cannot overwrite a newer success and unchanged data still updates freshness', async () => {
    const f = fixture(); const old = f.commit(), next = f.commit();
    f.map.source.dataset.refreshedAt = '2026-11-20T10:01:00+07:00'; next.ok(); await tick(); old.fail();
    assert.equal(f.nodes.sync.dataset.stale, 'false');
    assert.match(f.nodes['sync-time'].textContent, /10.01.00/);
    f.commit().fail(); f.sync.sourceUpdated(); assert.equal(f.nodes.sync.dataset.stale, 'true');
    f.map.source.dataset.refreshedAt = '2026-11-20T10:01:30+07:00'; f.sync.sourceUpdated(); assert.equal(f.nodes.sync.dataset.stale, 'false');
    f.sync.dispose();
});

test('failed retry is retryable and disposal removes handlers and ignores pending callbacks', async () => {
    const f = fixture(() => { throw new Error('offline'); });
    f.commit().fail(); f.nodes.refresh.dispatchEvent(new Event('click'));
    assert.equal(f.nodes.refresh.disabled, false); assert.equal(f.nodes.sync.dataset.stale, 'true');
    const pending = f.commit(); f.sync.dispose(); pending.fail(); pending.ok(); await tick();
    const count = f.refreshes; f.nodes.refresh.dispatchEvent(new Event('click')); assert.equal(f.refreshes, count); assert.equal(f.cleaned, 1);
});
