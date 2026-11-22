import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import * as THREE from 'three';
import { RoundedBoxGeometry } from 'three/addons/geometries/RoundedBoxGeometry.js';
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js';
import * as layout from '../../resources/js/room-map-layout.js';
import { createCageGeometry, CAGE_STYLES } from '../../resources/js/room-map-cage.js';
import { PLAN, blockPlan, roomBlueprint, placeLocations, mapped, sameRoom, layoutLocations, locationLayout, preferredRoomLayout, locationGeometryLabel } from '../../resources/js/room-map-layout.js';

const room = number => ({ ...PLAN.find(room => room.number === number), key: String(number) });
const location = (block, lane, depth, extra = {}) => ({ id: 1, room: '5', block, lane, depth, position_number: (lane - 1) * 2 + depth, ...extra });
const rack = (column, level, extra = {}) => ({ id: column * 10 + level, room: '3', row: 0, column, rack_code: 'A', rack_column: column, rack_level: level, ...extra });

test('rooms 7–8 remain separate schematic areas and draw only valid registered positions', () => {
    const locations = [location('A', 1, 1, { room: '7' }), location('A', 1, 2, { room: '7', id: 2 }),
        location('A', 2, 1, { room: '7', id: 3 }), location('A', 1, 1, { room: '8', id: 4 })];
    assert.deepEqual(layout.displayRooms([]), PLAN);
    assert.equal(PLAN.length, 6);
    assert.equal(layout.displayRooms(locations).length, 8);
    assert.equal(layout.displayRooms(locations.slice(0, 3)).length, 7);
    assert.deepEqual(layout.displayRooms(locations, 'main'), PLAN);
    assert.deepEqual(layout.displayRooms(locations, 'schematic').map(room => room.number), [7, 8]);
    assert.deepEqual(layout.displayRooms([], 'schematic').map(room => room.number), [7, 8]);
    assert.equal(layout.roomArea('7K'), 'schematic');
    assert.equal(layout.roomArea('8'), 'schematic');
    assert.equal(layout.roomArea('A'), 'main');
    assert.equal(layout.areaLocations([...locations, location('B', 1, 1)], 'main').length, 1);
    assert.equal(layout.areaLocations([...locations, location('B', 1, 1)], 'schematic').length, 4);
    assert.equal(layout.roomLabel('7'), 'Kamar 7 · Skematis');
    assert.equal(layout.roomLabel('8K'), 'Kamar 8 · Skematis');
    assert.equal(sameRoom('7', '7K'), true);
    assert.equal(sameRoom('7', '8'), false);
    for (const number of [7, 8]) {
        assert.equal(blockPlan(String(number)), null, 'No invented architectural blueprint.');
        const area = { ...layout.displayRooms(locations).find(item => item.number === number), key: String(number) };
        assert.ok(PLAN.every(item => area.z - area.depth / 2 > item.z + item.depth / 2));
        assert.equal(roomBlueprint(area), null);
        const items = locations.filter(item => item.room === String(number));
        const points = placeLocations(items, area, 'block');
        assert.equal(points.length, items.length);
        assert.equal(new Set(points.map(item => `${item.x}:${item.z}`)).size, items.length);
        assert.ok(points.every(point => Number.isFinite(point.x) && Number.isFinite(point.z)));
        const changed = placeLocations(items.map(item => ({ ...item, code: 'NEW-TEXT', count: 9 })), area, 'block');
        assert.deepEqual(changed.map(({ x, z }) => [x, z]), points.map(({ x, z }) => [x, z]));
    }
    assert.ok(locations.every(mapped));
    for (const extra of [{ lane: 0 }, { lane: 51 }, { depth: 0 }, { depth: 3 }, { lane: 50, depth: 2 }, { position_number: 22 }, { block: '?' }, { block: 'I' }, { block: 'O' }]) {
        assert.equal(mapped({ ...locations[0], ...extra }), false);
    }
    assert.equal(blockPlan('3'), null, 'Room 3 still awaits the vendor.');
});

test('rack rooms select rack geometry while search can still select legacy locations', () => {
    const slots = [rack(1, 1), rack(1, 2), rack(2, 1), rack(2, 2)];
    const legacy = { id: 90, room: '3', row: 1, column: 1 };
    assert.equal(preferredRoomLayout([...slots, legacy]), 'rack');
    assert.equal(preferredRoomLayout([location('A', 1, 1)]), 'block');
    assert.equal(locationLayout(legacy), 'legacy');
    assert.equal(layout.roomMapLayout([...slots, legacy], 'block'), 'rack');
    assert.equal(layout.roomMapLayout([...slots, legacy], 'legacy'), 'legacy');
    assert.equal(layout.roomMapLayout([legacy], 'block'), 'block');
    assert.deepEqual(layout.visibleLayoutLocations([...slots, legacy, location('A', 1, 1)], 'block'), [...slots, location('A', 1, 1)]);
    assert.deepEqual(layout.visibleLayoutLocations([...slots, legacy], 'legacy'), [legacy]);
    assert.deepEqual(layoutLocations([...slots, legacy], 'rack'), slots);
    assert.deepEqual(layoutLocations([...slots, legacy], 'legacy'), [legacy]);
    assert.equal(placeLocations([...slots, legacy], room(3), 'legacy').length, 1);
    assert.equal(mapped(rack(1, 2)), true);
    assert.equal(mapped(rack(1, 0)), false);
    assert.equal(mapped(rack(0, 1)), false);
    assert.equal(locationGeometryLabel(rack(1, 2)), 'Rak A · Kolom 01 · Level rak 2');
});

test('all rack slots render with separate vertical levels in 3D and non-overlapping 2D tiles', () => {
    const slots = [rack(1, 1), rack(1, 2), rack(2, 1), rack(2, 2)];
    const points = placeLocations(slots, room(3), 'rack');
    assert.equal(points.length, 4);
    const [bottom, top, nextColumn] = points;
    assert.equal(bottom.x, top.x);
    assert.equal(bottom.z, top.z);
    assert.equal(bottom.y, 0);
    assert.ok(top.y > bottom.y + bottom.size * .7 + .3);
    assert.ok(nextColumn.x > bottom.x + bottom.size);
    assert.ok(top.mapZ + top.height / 2 < bottom.mapZ - bottom.height / 2);
    assert.equal(new Set(points.map(p => `${p.x}:${p.mapZ}`)).size, 4);
    assert.equal(new Set(points.map(p => `${p.x}:${p.y}:${p.z}`)).size, 4);
    const changed = placeLocations(slots.map(slot => ({ ...slot, code: 'TEXT-ONLY', count: 1 })), room(3), 'rack');
    assert.deepEqual(changed.map(({ x, y, z }) => [x, y, z]), points.map(({ x, y, z }) => [x, y, z]));
    const multiple = placeLocations([...slots, rack(1, 1, { rack_code: 'B' })], room(3), 'rack');
    assert.notEqual(multiple[0].z, multiple[4].z);
});

test('3D scene keeps upper pallets, empty shelf hit targets and selection at their rack height', () => {
    let RoomMap;
    const paint = new Proxy({}, { get: (_, key) => key === 'createRadialGradient' ? () => ({ addColorStop() {} }) : () => {} });
    const source = readFileSync(new URL('../../resources/js/room-map.js', import.meta.url), 'utf8').replace(/^import .*;$/gm, '');
    vm.runInNewContext(source, { ...layout, createCageGeometry, CAGE_STYLES, ROOM_COLORS: {}, HTMLElement: class {},
        customElements: { get() {}, define: (_, component) => RoomMap = component },
        document: { createElement: () => ({ getContext: () => paint, setAttribute() {}, style: { setProperty() {} } }) },
        performance, window: { matchMedia: () => ({ matches: true }) } });
    const map = new RoomMap();
    Object.assign(map, { THREE, RoundedBoxGeometry, mergeGeometries, scene: new THREE.Scene(), selectedRoom: '3', layout: 'block',
        renderer: { capabilities: { getMaxAnisotropy: () => 1 } }, render() {}, createMapLabels() {}, q: () => ({ append() {} }),
        createSelectionContour() {
            this.selectionContour ??= { hidden: true, setAttribute() {} };
            this.selectionSvg ??= { setAttribute() {} };
            this.selectionFlood ??= { setAttribute: (_, color) => { this.contourColor = color; } };
            this.selectionFilter ??= { setAttribute() {} };
            this.selectionPath ??= { setAttribute: (_, path) => { this.contourPath = path; } };
        },
        locations: [rack(1, 1), rack(1, 2), rack(2, 1), rack(2, 2)].map((slot, index) => ({ ...slot,
            tone: index < 2 ? 'full' : 'empty', levels: index < 2 ? [1] : [], cages: index < 2 ? [{ id: index + 1, level: 1, shape: 'plastic' }] : [] })) });
    map.buildScene(false);
    assert.equal(map.points.length, 4);
    const shelves = map.pickables.filter(mesh => mesh.isInstancedMesh && !mesh.userData.kind);
    assert.equal(shelves.reduce((total, mesh) => total + mesh.count, 0), 4);
    const frames = map.cageFrames.find(mesh => mesh.userData.shape === 'plastic');
    assert.equal(frames.count, 2);
    const bottom = new THREE.Matrix4(), top = new THREE.Matrix4();
    frames.getMatrixAt(0, bottom); frames.getMatrixAt(1, top);
    assert.ok(Math.abs((top.elements[13] - bottom.elements[13]) - map.points[1].y) < .00001);
    map.selectedCageId = 2;
    map.showHighlight(map.points[1], false);
    assert.equal(map.highlight.position.y, map.points[1].y);
    const cageMeshes = map.scene.children.filter(mesh => ['cage-frame', 'cage-load'].includes(mesh.userData.kind));
    assert.ok(cageMeshes.every(mesh => mesh.material.opacity === 1 && !mesh.material.transparent && mesh.material.depthWrite));
    assert.equal(map.contourColor, '#c77510');
    assert.equal(map.highlight.getObjectByName('selection-outline'), undefined);
    assert.equal(map.highlight.getObjectByName('location-brackets').visible, false);
    map.camera = new THREE.PerspectiveCamera(38, 800 / 600, .1, 2000);
    const selectedPoint = map.points[1];
    map.camera.position.set(selectedPoint.x + 6, selectedPoint.y + 8, selectedPoint.z + 12);
    map.camera.lookAt(selectedPoint.x, selectedPoint.y + .6, selectedPoint.z);
    map.camera.updateMatrixWorld(); map.scene.updateMatrixWorld(true);
    const silhouettes = map.selectedCageSilhouettes({ width: 800, height: 600 });
    assert.equal(silhouettes.length, 2, 'The contour follows the pallet and load separately before union.');
    assert.ok(silhouettes.every(hull => hull.length >= 3 && hull.length <= 6 && hull.every(p => Number.isFinite(p.x) && Number.isFinite(p.y))));
    map.q = () => ({ getBoundingClientRect: () => ({ width: 800, height: 600 }) });
    map.mode = '3d'; map.selectionLabel.offsetWidth = 120; map.selectionLabel.offsetHeight = 28;
    map.positionSelectionLabel();
    assert.equal(map.selectionLabel.hidden, false);
    assert.ok(parseFloat(map.selectionLabel.style.top) > map.selectionBounds.bottom);
    assert.equal((map.contourPath.match(/M/g) || []).length, 2);
    assert.equal(map.highlight.getObjectByName('selected-cage-copy'), undefined);
    assert.equal(map.highlight.getObjectByName('selection-tint'), undefined);
    let disposed = false;
    frames.geometry.addEventListener('dispose', () => { disposed = true; });
    map.clearHighlight();
    assert.equal(disposed, false, 'Clearing the selection must preserve shared cage geometry.');
    assert.ok(cageMeshes.every(mesh => mesh.material.opacity === 1 && !mesh.material.transparent && mesh.material.depthWrite));
    assert.equal(map.selectionLabel.hidden, true);
    assert.equal(map.selectionContour.hidden, true);
    map.selectedRoom = '';
    map.locations.push(location('B', 9, 1, { id: 91, tone: 'empty', levels: [], cages: [] }),
        { id: 92, room: '3', row: 1, column: 1, tone: 'empty', levels: [], cages: [] });
    map.buildScene(false);
    assert.equal(map.points.length, 5);
    assert.equal(map.points.filter(point => point.location.rack_code).length, 4);
    assert.equal(map.visibleLocations().length, 5);
    assert.ok(map.points.some(point => point.location.id === 91));
    assert.ok(!map.points.some(point => point.location.id === 92));
    map.layout = 'legacy';
    map.buildScene(false);
    assert.equal(map.points.length, 1);
    assert.equal(map.points[0].location.id, 92);
    map.clearScene();
});

test('2D overview and chamber detail share the same automatic block/rack selection', () => {
    const element = () => ({ children: [], style: { setProperty() {} }, setAttribute() {},
        append(...children) { this.children.push(...children); }, replaceChildren(...children) { this.children = children; },
        querySelectorAll() { return []; } });
    const context = { ...layout, locationCodeNode: () => element(), document: { createElementNS: element, createDocumentFragment: element } };
    const source = readFileSync(new URL('../../resources/js/room-map-2d.js', import.meta.url), 'utf8')
        .replace(/^import .*;$/gm, '').replace('export class RoomMap2D', 'class RoomMap2D');
    vm.runInNewContext(`${source}\nglobalThis.Map2D = RoomMap2D;`, context);
    const map = Object.create(context.Map2D.prototype);
    Object.assign(map, { svg: element(), colors: {}, paintView() {} });
    const slots = [rack(1, 1), rack(1, 2), rack(2, 1), rack(2, 2)];
    const legacy = { id: 92, room: '3', row: 1, column: 1 };
    const items = [...slots, legacy, location('B', 9, 1, { id: 91, code: '5-B17' })].map(item => ({ ...item, code: item.code || '3-A01-1', count: 0 }));
    map.update(items, '', null, 'block');
    assert.equal(map.points.length, 5);
    assert.equal(map.points.filter(point => point.location.rack_code).length, 4);
    map.update(items, '3', null, 'block');
    assert.equal(map.points.length, 4);
    assert.equal(new Set(map.points.map(point => `${point.x}:${point.z}`)).size, 4);
    map.update(items, '3', null, 'legacy');
    assert.equal(map.points.length, 1);
    assert.equal(map.points[0].location.id, legacy.id);
});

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

test('warehouse total stays global while main and schematic view counts change, and summary-only refresh is applied', () => {
    let RoomMap;
    const source = readFileSync(new URL('../../resources/js/room-map.js', import.meta.url), 'utf8').replace(/^import .*;$/gm, '');
    vm.runInNewContext(source, { ...layout, HTMLElement: class {}, customElements: { get() {}, define: (_, component) => RoomMap = component } });
    const map = new RoomMap(), total = {}, note = {}, search = { hidden: true };
    const locations = [location('A', 1, 1, {room: '1', count: 1}), location('A', 1, 1, {room: '7', count: 1}), location('A', 1, 1, {room: '8', count: 1})];
    Object.assign(map, { locations, area: 'main', selectedRoom: '', layout: 'block', rackView: () => false,
        source: {textContent: JSON.stringify(locations), dataset: {occupancy: JSON.stringify({total: 192, kosong: 61})}},
        q: selector => selector === '[data-map-totals]' ? total : selector === '[data-search-results]' ? search : note,
        visibleLocations: () => layout.areaLocations(map.locations, map.area), updateOptions() {}, updateViews() { this.updateOverview(); } });
    map.readData();
    assert.match(total.textContent, /Seluruh gudang: 131 terisi \/ 192 lokasi aktif · Tampilan ini: 1 terisi \/ 1 lokasi/);
    map.area = 'schematic'; map.updateOverview();
    assert.match(total.textContent, /Seluruh gudang: 131 terisi \/ 192 lokasi aktif · Tampilan ini: 2 terisi \/ 2 lokasi/);
    map.source.dataset.occupancy = JSON.stringify({total: 193, kosong: 61});
    map.readData();
    assert.match(total.textContent, /Seluruh gudang: 132 terisi \/ 193 lokasi aktif/);
});
