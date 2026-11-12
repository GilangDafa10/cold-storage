import test from 'node:test';
import assert from 'node:assert/strict';
import {matchesTaskBarcode, explainScanMismatch} from '../../resources/js/pda-scan-identity.js';
import {makeEvent, ServerClock} from '../../resources/js/pda-offline.js';
import {makePutawayEvent} from '../../resources/js/pda-putaway.js';

const task = {id: 12, code: 'A-0001', barcode: 'PLATE-A-0001', receipt_number: 'R00000012',
    scan_codes: ['A-0001', 'PLATE-A-0001', 'R00000012'], own: true, claim_token: 'claim',
    zoned: true, scan_code: 'PLATE-A-0001', finalization: 'room_prepare', planned: 10, remaining: 10,
    location_id: 1, location: '1-01-01', unit: 'dus'};
const clock = new ServerClock('2026-11-12T08:00:00Z', () => 0);

test('plate and receipt scans produce queue events tied to the same stock and claim', () => {
    for (const code of task.scan_codes) {
        assert.equal(matchesTaskBarcode(task, ` ${code} `), true);
        const putaway = makePutawayEvent(task, code, '', 'device', clock, [], () => 'putaway-event');
        assert.equal(putaway.cage_id, task.id);
        assert.equal(putaway.barcode, code);
        assert.equal(putaway.claim_token, task.claim_token);
        const pick = makeEvent(task, 10, null, 'device', clock, () => 'pick-event', code);
        assert.equal(pick.pick_id, task.id);
        assert.equal(pick.barcode, code);
        assert.equal(pick.claim_token, task.claim_token);
    }
    for (const stale of ['R00000011', 'A-0002', '']) {
        assert.equal(matchesTaskBarcode(task, stale), false);
        if (stale) assert.throws(() => makePutawayEvent(task, stale, '', 'device', clock), /Barcode/);
        assert.throws(() => makeEvent(task, 10, null, 'device', clock, () => 'event', stale), /identitas/);
    }
});

test('legacy cached tasks still accept their original scan while partial dispatch uses order identity', () => {
    const legacy = {...task}; delete legacy.scan_codes; delete legacy.receipt_number;
    assert.equal(matchesTaskBarcode(legacy, legacy.scan_code), true);
    assert.equal(matchesTaskBarcode(legacy, task.receipt_number), false);
    assert.equal(makeEvent(legacy, 10, null, 'device', clock, () => 'legacy').barcode, legacy.scan_code);
    const partial = {...task, scan_codes: ['OUT-261112-0001'], scan_code: 'OUT-261112-0001'};
    assert.equal(matchesTaskBarcode(partial, partial.scan_code), true);
    assert.equal(matchesTaskBarcode(partial, task.receipt_number), false);
    assert.equal(matchesTaskBarcode(partial, task.barcode), false);
});

test('online closed receipt errors show exit date; offline mismatches remain rejected without API calls', async () => {
    let calls = 0;
    const message = 'Stok ini sudah keluar pada 11/11/2026 14:00 WIB.';
    const api = async (action, payload) => {
        calls++;
        assert.equal(action, 'scan-identity');
        assert.deepEqual(payload, {barcode: 'R00000011'});
        throw new Error(message);
    };
    assert.equal(await explainScanMismatch('R00000011', api, true, 'Tidak cocok'), message);
    assert.equal(await explainScanMismatch('R00000011', api, false, 'Tidak cocok'), 'Tidak cocok');
    assert.equal(await explainScanMismatch('PLATE-OTHER', api, true, 'Tidak cocok'), 'Tidak cocok');
    assert.equal(calls, 1);
    assert.equal(await explainScanMismatch(task.receipt_number, async () => ({}), true, 'Tugas lain'), 'Tugas lain');
});
