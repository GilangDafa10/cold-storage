// Schematic material colors, independent of the location status palette.
export const CAGE_STYLES = {
    metal: { color: '#a7bdc9', metalness: .35, roughness: .48 },
    wood: { color: '#b78a53', metalness: 0, roughness: .82 },
    plastic: { color: '#7894a6', metalness: 0, roughness: .6 },
    neutral: { color: '#a8adb2', metalness: 0, roughness: .75 },
};

export function createCageGeometry(T, mergeGeometries, shape = 'metal', RoundedBoxGeometry) {
    const parts = [];
    const rail = (x,y,z,w,h,d) => parts.push(new RoundedBoxGeometry(w,h,d,2,Math.min(.012,w*.15,h*.15,d*.15)).translate(x,y,z));
    if (shape !== 'metal') {
        if (shape === 'wood') {
            for (const x of [-.4,0,.4]) rail(x,-.39,0,.13,.19,.95);
            for (const z of [-.4,-.2,0,.2,.4]) rail(0,-.265,z,.98,.06,.145);
            for (const x of [-.4,0,.4]) rail(x,-.475,0,.16,.035,.95);
        } else if (shape === 'plastic') {
            for (const x of [-.39,0,.39]) for (const z of [-.39,0,.39]) rail(x,-.4,z,.17,.18,.17);
            for (const z of [-.42,-.21,0,.21,.42]) rail(0,-.275,z,.98,.075,.14);
            for (const x of [-.46,.46]) rail(x,-.275,0,.06,.075,.98);
            for (const x of [-.39,0,.39]) rail(x,-.48,0,.17,.035,.95);
        } else {
            rail(0,-.36,0,.94,.24,.94);
        }
        const geometry = mergeGeometries(parts);
        parts.forEach(part => part.dispose());
        return geometry;
    }
    for (const x of [-.46,.46]) for (const z of [-.46,.46]) {
        rail(x,-.435,z,.075,.13,.075); // feet
        rail(x,.055,z,.055,.78,.055); // corner posts
    }
    rail(0,-.34,0,.98,.07,.98);
    for (const y of [-.29,.44]) {
        for (const z of [-.46,.46]) rail(0,y,z,.96,.045,.045);
        for (const x of [-.46,.46]) rail(x,y,0,.045,.045,.96);
    }
    for (const offset of [-.28,-.14,0,.14,.28]) {
        for (const side of [-.46,.46]) {
            rail(offset,.06,side,.014,.72,.014);
            rail(side,.06,offset,.014,.72,.014);
        }
    }
    for (const y of [-.16,.04,.24]) for (const side of [-.46,.46]) {
        rail(0,y,side,.92,.014,.014);
        rail(side,y,0,.014,.014,.92);
    }
    // Identification plate on the front wire panel.
    rail(0,-.15,.477,.21,.095,.018);
    const geometry = mergeGeometries(parts);
    parts.forEach(part => part.dispose());
    return geometry;
}
