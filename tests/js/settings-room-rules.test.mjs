import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const template = readFileSync(new URL('../../resources/views/filament/pages/pengaturan.blade.php', import.meta.url), 'utf8');
const expression = template.match(/x-data="([\s\S]*?)"\s*x-init=/)?.[1];
assert.ok(expression, 'Settings change tracking must exist');
function fixture(data) {
    const context = { $wire: { data } };
    const state = vm.runInNewContext('(' + expression + ')', context);
    state.baseline = state.snapshot(data);
    return { state, context };
}
const room = { chamber:'5', size:'large', halal_policy:'halal', categories:['meat'] };

test('editing an existing room size, zone or category reveals Save without changing the row count', () => {
    for (const change of [{size:'medium'}, {halal_policy:'non_halal'}, {categories:['fish']}]) {
        const data = { room_storage_rules:{a:{...room}}, company_name:'Kent' };
        const f = fixture(data);
        assert.equal(f.state.hasChanges, false);
        data.room_storage_rules.a = {...room, ...change};
        assert.equal(f.state.hasChanges, true);
        f.state.baseline = f.state.snapshot(data);
        assert.equal(f.state.hasChanges, false);
    }
});

test('regenerated repeater keys and equivalent category ordering do not falsely mark settings dirty', () => {
    const data = { room_storage_rules:{a:{...room, categories:['meat','fish']}} };
    const f = fixture(data);
    f.context.$wire.data = { room_storage_rules:{newKey:{...room, categories:['fish','meat']}} };
    assert.equal(f.state.hasChanges, false);
    f.context.$wire.data.room_storage_rules.second = {...room, chamber:'2'};
    assert.equal(f.state.hasChanges, true);
});

test('adding or removing room rules and changing a threshold are detected', () => {
    const data = {room_storage_rules:{a:{...room}}, large_lot_min_cages:null};
    const f = fixture(data);
    delete data.room_storage_rules.a;
    assert.equal(f.state.hasChanges, true);
    data.room_storage_rules.a = {...room};
    assert.equal(f.state.hasChanges, false);
    data.large_lot_min_cages = 10;
    assert.equal(f.state.hasChanges, true);
});
