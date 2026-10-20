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
export const roomNumber = room => ({ A: 1, B: 2, C: 3 }[String(room).toUpperCase()] || Number(String(room).match(/^([1-6])K?$/i)?.[1]) || null);
export const roomLabel = room => roomNumber(room) ? `Kamar ${roomNumber(room)}${/^[ABC]$/i.test(room) ? ` · ${room}` : ''}` : `Kamar ${room}`;
export const mapped = location => Number.isInteger(location.row) && location.row > 0 && Number.isInteger(location.column) && location.column > 0;
export function placeLocations(locations, room) {
    const items = locations.filter(mapped);
    const rows = Math.max(1, ...items.map(item => item.row));
    const columns = Math.max(1, ...items.map(item => item.column));
    const stepX = (room.width - 3) / columns;
    const stepZ = (room.depth - 4) / rows;
    const size = Math.min(stepX * .72, stepZ * .72, 3.2);
    return items.map(location => ({ location, size, x: room.x - (room.width - 3) / 2 + (location.column - .5) * stepX, z: room.z - (room.depth - 4) / 2 + (location.row - .5) * stepZ }));
}
