const normalize = value => String(value ?? '').trim().replace(/\s+/g, '').toLowerCase();

// Search across all rooms, including empty locations and only currently stored cages.
export function searchMap(locations, query) {
    const term = normalize(query);
    if (!term) return [];
    const matches = [];
    const add = (code, location, cage = null) => {
        const key = normalize(code);
        if (!key || !key.includes(term)) return;
        matches.push({ code, location, cage, rank:key === term ? 0 : key.startsWith(term) ? 1 : 2 });
    };
    for (const location of locations) {
        add(location.code, location);
        for (const cage of location.cages || []) add(cage.code, location, cage);
    }
    return matches.sort((a,b) => a.rank-b.rank || a.code.localeCompare(b.code, 'id', {numeric:true}));
}
