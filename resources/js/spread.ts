export type Point = { x: number; y: number };
export type Disc = Point & { r: number };

/**
 * Screen offsets that move round markers clear of each other, so a guess close to
 * another (or to the answer) isn't hidden under it. `fixed` discs never move. The
 * rest are placed in order, each pushed straight out from whatever it overlaps.
 */
export function spreadMarkers(fixed: Disc[], markers: Disc[], gap = 2): Point[] {
    const placed = [...fixed];

    return markers.map((m, i) => {
        let { x, y } = m;

        for (let attempt = 0; attempt < 20; attempt++) {
            const hit = placed.find((p) => Math.hypot(x - p.x, y - p.y) < p.r + m.r + gap - 0.001);
            if (!hit) break;

            let dx = x - hit.x;
            let dy = y - hit.y;
            let distance = Math.hypot(dx, dy);

            if (distance < 0.01) {
                // Exactly on top: pick a direction, varied so a stack fans out.
                const angle = -Math.PI / 4 + i * 2.4;
                [dx, dy, distance] = [Math.cos(angle), Math.sin(angle), 1];
            }

            const clear = hit.r + m.r + gap;
            x = hit.x + (dx / distance) * clear;
            y = hit.y + (dy / distance) * clear;
        }

        placed.push({ x, y, r: m.r });

        return { x: x - m.x, y: y - m.y };
    });
}
