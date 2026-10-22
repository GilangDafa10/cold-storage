export function overlaps(a, b, gap = 5) {
    return a.left < b.right + gap && a.right + gap > b.left && a.top < b.bottom + gap && a.bottom + gap > b.top;
}

// Find a nearby callout that stays in the viewport and off stock/other labels.
// Return null when the available space is exhausted instead of overlapping data.
export function placeLabel(anchor, width, height, viewport, obstacles, maxDistance = 80) {
    const margin = 6;
    if (width > viewport.width - margin*2 || height > viewport.height - margin*2) return null;
    const candidates = [];
    const add = (center, top) => {
        const left = Math.max(margin,Math.min(viewport.width-width-margin,center-width/2));
        const y = Math.max(margin,Math.min(viewport.height-height-margin,top));
        candidates.push({left,right:left+width,top:y,bottom:y+height});
    };
    for (let ring = 0; ring <= 4; ring++) {
        for (let x = -ring; x <= ring; x++) for (let y = -ring; y <= ring; y++) {
            if (Math.max(Math.abs(x),Math.abs(y)) !== ring) continue;
            add(anchor.x+x*(width+8),anchor.y+y*(height+8));
        }
    }
    // Edge candidates keep labels close to a tall stack's sides.
    for (const obstacle of obstacles) {
        for (const center of [obstacle.left-width/2-6,obstacle.right+width/2+6,anchor.x]) {
            for (const top of [anchor.y,obstacle.top-height-6,obstacle.bottom+6]) add(center,top);
        }
    }
    candidates.sort((a,b) => Math.hypot((a.left+a.right)/2-anchor.x,a.top-anchor.y)-Math.hypot((b.left+b.right)/2-anchor.x,b.top-anchor.y));
    return candidates.find(candidate => Math.hypot((candidate.left+candidate.right)/2-anchor.x,candidate.top-anchor.y) <= maxDistance
        && !obstacles.some(obstacle => overlaps(candidate,obstacle))) ?? null;
}
