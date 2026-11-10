import test from 'node:test';
import assert from 'node:assert/strict';
import { PLAN, blockPlan, roomBlueprint, placeLocations, mapped, sameRoom, layoutLocations } from '../../resources/js/room-map-layout.js';

const room = number => ({ ...PLAN.find(room => room.number === number), key: String(number) });
const location = (block, lane, depth, extra = {}) => ({ id: 1, room: '5', block, lane, depth, position_number: (lane - 1) * 2 + depth, ...extra });

test('all floor reference cells match the approved 966-cell distribution and omit rack room', () => {
    const counts = [1, 2, 3, 4, 5, 6].map(number => blockPlan(number)?.cells.length ?? 0);
    assert.deepEqual(counts, [186, 250, 0, 94, 250, 186]);
    assert.equal(counts.reduce((sum, count) => sum + count, 0), 966);
    for (const number of [1, 2, 4, 5, 6]) {
        const plan = blockPlan(number);
        assert.equal(new Set(plan.cells.map(cell => `${cell.block}-${cell.lane}-${cell.depth}`)).size, plan.cells.length);
        assert.equal(new Set(plan.cells.map(cell => `${cell.x}-${cell.z}`)).size, plan.cells.length);
        assert.ok(plan.blocks.every(block => !['I', 'O'].includes(block.letter)));
    }
});

test('large and medium rooms face alternating aisles, with rear depth away from each aisle', () => {
    for (const number of [1, 2, 5, 6]) {
        const cells = blockPlan(number).cells;
        const cell = (block, depth) => cells.find(cell => cell.block === block && cell.lane === 1 && cell.depth === depth);
        for (const block of ['A', 'C', 'E', 'G']) assert.ok(cell(block, 1).x > cell(block, 2).x);
        for (const block of ['B', 'D', 'F', 'H']) assert.ok(cell(block, 1).x < cell(block, 2).x);
        assert.ok(cell('J', 1).z < cell('J', 2).z);
        assert.ok(cells.find(cell => cell.block === 'B' && cell.lane === 2).z < cell('B', 1).z);
        assert.ok(cells.find(cell => cell.block === 'J' && cell.lane === 2).x > cell('J', 1).x);
    }
});

test('CS-4 uses rear-corner access for A/C, first-aisle access for B/D/E/F and skips E2/F2', () => {
    const { cells } = blockPlan(4);
    for (const block of ['A', 'C', 'E', 'F']) {
        const front = cells.find(cell => cell.block === block && cell.lane === 2 && cell.depth === 1);
        const back = cells.find(cell => cell.block === block && cell.lane === 2 && cell.depth === 2);
        assert.ok(front.z < back.z);
    }
    for (const block of ['B', 'D']) {
        const [front, back] = [1, 2].map(depth => cells.find(cell => cell.block === block && cell.lane === 2 && cell.depth === depth));
        assert.ok(front.z > back.z);
    }
    for (const block of ['E', 'F']) {
        assert.equal(cells.filter(cell => cell.block === block).length, 15);
        assert.equal(cells.some(cell => cell.block === block && cell.position_number === 2), false);
        assert.equal(cells.some(cell => cell.block === block && cell.position_number === 1), true);
    }
    const e1 = cells.find(cell => cell.block === 'E' && cell.position_number === 1);
    const e3 = cells.find(cell => cell.block === 'E' && cell.position_number === 3);
    const f1 = cells.find(cell => cell.block === 'F' && cell.position_number === 1);
    assert.ok(e1.x > e3.x);
    assert.ok(e1.x < f1.x);
});

test('location placement uses stored geometry, never barcode text or current occupancy', () => {
    const a = location('B', 9, 1, { code: 'UNRELATED', count: 0 });
    const b = { ...a, code: '5-Z99', count: 8 };
    const [first] = placeLocations([a], room(5), 'block');
    const [second] = placeLocations([b], room(5), 'block');
    assert.equal(first.x, second.x); assert.equal(first.z, second.z);
    const before = placeLocations([a], room(5), 'block')[0];
    const after = placeLocations([a, location('H', 14, 2)], room(5), 'block')[0];
    assert.deepEqual([before.x, before.z], [after.x, after.z]);
    assert.equal(mapped({ ...a, lane: 99 }), false);
    assert.equal(mapped({ ...a, position_number: 18 }), false);
    assert.equal(mapped(location('E', 1, 2, { room: '4' })), false);
    assert.equal(mapped(location('A', 1, 1, { room: '3' })), false);
});

test('reference slots are separate from real records and the legacy grid stays selectable', () => {
    const legacy = { id: 2, room: '5K', row: 3, column: 2 };
    const real = location('B', 9, 1);
    assert.equal(placeLocations([], room(5), 'block').length, 0);
    assert.equal(roomBlueprint(room(5)).cells.length, 250);
    assert.deepEqual(layoutLocations([legacy, real], 'block'), [real]);
    assert.deepEqual(layoutLocations([legacy, real], 'legacy'), [legacy]);
    assert.equal(placeLocations([legacy, real], room(5), 'legacy').length, 1);
    assert.equal(sameRoom('5', '5K'), true);
    assert.equal(sameRoom('A', '1'), true);
    assert.equal(sameRoom('4', '5'), false);
});

test('reference cells remain within every physical room, with space for the entry and aisles', () => {
    for (const number of [1, 2, 4, 5, 6]) {
        const physical = room(number), plan = roomBlueprint(physical);
        for (const cell of plan.cells) {
            assert.ok(cell.x - cell.size / 2 > physical.x - physical.width / 2);
            assert.ok(cell.x + cell.size / 2 < physical.x + physical.width / 2);
            assert.ok(cell.z - cell.size / 2 > physical.z - physical.depth / 2);
            assert.ok(cell.z + cell.size / 2 < physical.z + physical.depth / 2);
            assert.ok(plan.aisles.every(aisle => !(cell.x > aisle.x && cell.x < aisle.x + aisle.width && cell.z > aisle.z && cell.z < aisle.z + aisle.height)));
        }
    }
});
