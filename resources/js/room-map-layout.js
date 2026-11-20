// Relative floor dimensions from the supplied level-1 plan (132 m × 42 m).
// Vertical dimensions and cage sizes are schematic, never surveying data.
export const PLAN = [
    { number: 5, x: -45, z: -9, width: 42, depth: 24 },
    { number: 6, x: -45, z: 12, width: 42, depth: 18 },
    { number: 4, x: -12, z: -12, width: 24, depth: 18 },
    { number: 3, x: 12, z: -12, width: 24, depth: 18 },
    { number: 2, x: 45, z: -9, width: 42, depth: 24 },
    { number: 1, x: 45, z: 12, width: 42, depth: 18 },
];
// These areas have no approved architectural drawing. Keep them outside PLAN.
export const SCHEMATIC_ROOMS = [
    { number: 7, x: -28, z: 59, width: 42, depth: 24, schematic: true },
    { number: 8, x: 28, z: 59, width: 42, depth: 24, schematic: true },
];
export const roomNumber = room => ({ A: 1, B: 2, C: 3 }[String(room).toUpperCase()] || Number(String(room).match(/^([1-8])K?$/i)?.[1]) || null);
export const isSchematicRoom = room => [7, 8].includes(roomNumber(room));
export const roomArea = room => isSchematicRoom(room) ? 'schematic' : 'main';
export const areaLocations = (locations, area) => locations.filter(location => roomArea(location.room) === area);
export const displayRooms = (locations, area = 'all') => [...PLAN, ...SCHEMATIC_ROOMS.filter(room => area === 'schematic' || locations.some(location => roomNumber(location.room) === room.number))]
    .filter(room => area === 'all' || roomArea(room.number) === area);
export const roomLabel = room => roomNumber(room) ? `Kamar ${roomNumber(room)}${isSchematicRoom(room) ? ' · Skematis' : /^[ABC]$/i.test(room) ? ` · ${room}` : ''}` : `Kamar ${room}`;
export const sameRoom = (a, b) => roomNumber(a) && roomNumber(b) ? roomNumber(a) === roomNumber(b) : String(a) === String(b);
export const isBlockLocation = location => Boolean(location.block);
export const isRackLocation = location => Boolean(location.rack_code);
export const locationLayout = location => isRackLocation(location) ? 'rack' : isBlockLocation(location) ? 'block' : 'legacy';
export const preferredRoomLayout = locations => ['block', 'rack', 'legacy'].find(layout => locations.some(location => locationLayout(location) === layout)) || 'block';
export const roomMapLayout = (locations, format) => format === 'legacy' ? 'legacy' : preferredRoomLayout(locations.filter(location => locationLayout(location) !== 'legacy'));
export const visibleLayoutLocations = (locations, format) => locations.filter(location => (locationLayout(location) === 'legacy') === (format === 'legacy'));
const rackMapped = location => isRackLocation(location) && Number.isInteger(location.rack_column) && location.rack_column > 0 && Number.isInteger(location.rack_level) && location.rack_level > 0;
const legacyMapped = location => locationLayout(location) === 'legacy' && Number.isInteger(location.row) && location.row > 0 && Number.isInteger(location.column) && location.column > 0;

// Schematic cell coordinates follow the three diagrams in the November 9 brief.
// Letters mark the aisle side. Numbers run away from the door; depth 1 faces the aisle.
const plans = new Map();
const cellIndexes = new Map();
export const cellKey = cell => `${cell.block}:${cell.lane}:${cell.depth}`;
export function blockPlan(room) {
    const number = roomNumber(room);
    if (plans.has(number)) return plans.get(number);
    const small = number === 4, large = [2, 5].includes(number);
    if (![1, 2, 4, 5, 6].includes(number)) return null; // CS-3 awaits the rack vendor's drawing.
    const plan = { type: small ? 'Kecil' : large ? 'Besar' : 'Sedang', width: small ? 19 : 31, height: small ? 13 : large ? 20 : 16, blocks: [], aisles: [], cells: [] };
    const add = (letter, lanes, x, z, axis, face, missing = [], reverse = false) => {
        const vertical = axis === 'z', direction = vertical ? '↑' : reverse ? '←' : '→';
        const block = { letter, lanes, x, z, width: vertical ? 2 : lanes, height: vertical ? lanes : 2, direction, face };
        for (let lane = 1; lane <= lanes; lane++) for (let depth = 1; depth <= 2; depth++) {
            const position = (lane - 1) * 2 + depth;
            if (missing.includes(position)) continue;
            const across = vertical ? (face === 'right' ? 2 - depth : depth - 1) : (face === 'bottom' ? 2 - depth : depth - 1);
            const along = vertical || reverse ? lanes - lane : lane - 1;
            plan.cells.push({ block: letter, lane, depth, position_number: position, x: x + (vertical ? across : along) + .5, z: z + (vertical ? along : across) + .5 });
        }
        if (vertical) {
            block.labelX = x + (face === 'right' ? 2.75 : -.75);
            block.labelZ = z + lanes * (face === 'right' ? .35 : .65);
        } else {
            block.labelX = x + lanes / 2;
            block.labelZ = z + (face === 'bottom' ? 2.65 : -.65);
        }
        plan.blocks.push(block);
    };
    if (small) {
        add('A', 8, 0, 2, 'x', 'top', [], true); add('B', 8, 0, 4, 'x', 'bottom', [], true);
        add('C', 8, 11, 2, 'x', 'top'); add('D', 8, 11, 4, 'x', 'bottom');
        // Left blocks number away from the central door, towards the left wall.
        add('E', 8, 0, 9, 'x', 'top', [2], true); add('F', 8, 11, 9, 'x', 'top', [2]);
        plan.aisles = [{ x: 0, z: 0, width: 19, height: 2, label: 'Jalan pojok' }, { x: 0, z: 6, width: 19, height: 3, label: 'Jalan pertama' }, { x: 8, z: 2, width: 3, height: 11, label: 'Jalan' }];
        plan.door = { x: 9.5, z: 13, axis: 'x' };
    } else {
        const wall = large ? 14 : 10, middle = large ? 12 : 8;
        add('A', wall, 0, 0, 'z', 'right');
        for (const [left, right, x] of [['B', 'C', 5.75], ['D', 'E', 13.5], ['F', 'G', 21.25]]) {
            add(left, middle, x, 0, 'z', 'left'); add(right, middle, x + 2, 0, 'z', 'right');
        }
        add('H', wall, 29, 0, 'z', 'left');
        add('J', 25, 6, wall + 4, 'x', 'top');
        plan.aisles = [2, 9.75, 17.5, 25.25].map(x => ({ x, z: 0, width: 3.75, height: wall + 4, label: 'Jalan' }));
        plan.aisles.push({ x: 0, z: wall, width: 31, height: 4, label: 'Jalan' });
        plan.door = { x: 0, z: wall + 4.8, axis: 'z' };
    }
    plans.set(number, plan);
    cellIndexes.set(number, new Map(plan.cells.map(cell => [cellKey(cell), cell])));
    return plan;
}

function blockCell(location) {
    if (!isBlockLocation(location) || !Number.isInteger(location.lane) || !Number.isInteger(location.depth)) return null;
    if (isSchematicRoom(location.room)) {
        const position = (location.lane - 1) * 2 + location.depth;
        return /^[A-HJ-NP-Z]$/.test(location.block) && location.lane >= 1 && location.lane <= 50 && [1, 2].includes(location.depth) && position <= 99
            && (location.position_number == null || location.position_number === position) ? location : null;
    }
    if (!blockPlan(location.room)) return null;
    const cell = cellIndexes.get(roomNumber(location.room)).get(cellKey(location));
    return cell && (location.position_number == null || cell.position_number === location.position_number) ? cell : null;
}
export const mapped = location => isRackLocation(location) ? rackMapped(location) : isBlockLocation(location) ? Boolean(blockCell(location)) : legacyMapped(location);
export const layoutLocations = (locations, layout) => locations.filter(location => locationLayout(location) === layout);
export const locationGeometryLabel = location => isRackLocation(location)
    ? `Rak ${location.rack_code} · Kolom ${String(location.rack_column).padStart(2, '0')} · Level rak ${location.rack_level}`
    : isBlockLocation(location)
    ? `Blok ${location.block} · Lajur ${location.lane} · Kedalaman ${location.depth} (${location.depth === 1 ? 'depan' : 'belakang'})`
    : `Baris ${String(location.row).padStart(2, '0')} · Kolom ${String(location.column).padStart(2, '0')}`;

export function roomBlueprint(room) {
    const plan = blockPlan(room.key ?? room.number);
    if (!plan) return null;
    const unit = Math.min((room.width - 3) / plan.width, (room.depth - 4) / plan.height);
    const left = room.x - plan.width * unit / 2, rear = room.z + 1 - plan.height * unit / 2;
    const point = item => ({ ...item, x: left + item.x * unit, z: rear + item.z * unit });
    const door = point(plan.door);
    if (door.axis === 'z') door.x = room.x - room.width / 2;
    else door.z = room.z + room.depth / 2;
    return { ...plan, unit, cells: plan.cells.map(cell => ({ ...point(cell), size: unit * .76 })),
        blocks: plan.blocks.map(block => ({ ...point(block), width: block.width * unit, height: block.height * unit, labelX: left + block.labelX * unit, labelZ: rear + block.labelZ * unit })),
        aisles: plan.aisles.map(aisle => ({ ...point(aisle), width: aisle.width * unit, height: aisle.height * unit })), door };
}

export function placeLocations(locations, room, layout = 'legacy') {
    if (layout === 'rack') {
        const items = locations.filter(rackMapped);
        const racks = [...new Set(items.map(item => item.rack_code))].sort((a, b) => a.localeCompare(b, 'id', { numeric: true }));
        const columns = Math.max(1, ...items.map(item => item.rack_column));
        const levels = Math.max(1, ...items.map(item => item.rack_level));
        const stepX = Math.min(5, (room.width - 5) / columns);
        const stepZ = (room.depth - 4) / Math.max(1, racks.length);
        const size = Math.min(3.2, stepX * .7, stepZ * .45);
        const elevationStep = Math.min(4.5, stepZ / levels);
        return items.map(location => {
            const rackZ = room.z + (racks.indexOf(location.rack_code) - (racks.length - 1) / 2) * stepZ;
            return { location, size, x: room.x + (location.rack_column - (columns + 1) / 2) * stepX,
                z: rackZ, y: (location.rack_level - 1) * size * 1.05,
                mapZ: rackZ + ((levels + 1) / 2 - location.rack_level) * elevationStep,
                width: stepX * .85, height: elevationStep * .78 };
        });
    }
    if (layout === 'block') {
        if (isSchematicRoom(room.key ?? room.number)) {
            const items = layoutLocations(locations, layout).filter(mapped);
            const lanes = [...new Set(items.map(item => `${item.block}:${item.lane}`))].sort((a, b) => a.localeCompare(b, 'id', { numeric: true }));
            const columns = Math.max(1, Math.ceil(Math.sqrt(lanes.length)));
            const rows = Math.max(1, Math.ceil(lanes.length / columns));
            const stepX = (room.width - 6) / columns, stepZ = (room.depth - 6) / rows;
            const size = Math.min(3.2, stepX * .6, stepZ * .32);
            // Only registered locations are shown; positions do not claim a physical aisle or door.
            return items.map(location => {
                const index = lanes.indexOf(`${location.block}:${location.lane}`);
                return { location, size, x: room.x + (index % columns - (columns - 1) / 2) * stepX,
                    z: room.z + (Math.floor(index / columns) - (rows - 1) / 2) * stepZ + (1.5 - location.depth) * size * 1.3 };
            });
        }
        const blueprint = roomBlueprint(room);
        if (!blueprint) return [];
        return layoutLocations(locations, layout).filter(mapped).map(location => {
            const cell = blueprint.cells.find(cell => cell.block === location.block && cell.lane === location.lane && cell.depth === location.depth);
            return { ...cell, location };
        });
    }
    const items = locations.filter(legacyMapped);
    const rows = Math.max(1, ...items.map(item => item.row));
    const columns = Math.max(1, ...items.map(item => item.column));
    const stepX = (room.width - 3) / columns;
    const stepZ = (room.depth - 4) / rows;
    const size = Math.min(stepX * .72, stepZ * .72, 3.2);
    return items.map(location => ({ location, size, x: room.x - (room.width - 3) / 2 + (location.column - .5) * stepX, z: room.z - (room.depth - 4) / 2 + (location.row - .5) * stepZ }));
}
