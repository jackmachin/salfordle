import { describe, expect, it } from 'vitest';
import { spreadMarkers, type Disc } from './spread';

function moved(m: Disc, offset: { x: number; y: number }): Disc {
    return { x: m.x + offset.x, y: m.y + offset.y, r: m.r };
}

function overlaps(a: Disc, b: Disc, gap = 2): boolean {
    return Math.hypot(a.x - b.x, a.y - b.y) < a.r + b.r + gap - 0.01;
}

describe('spreadMarkers', () => {
    it('leaves markers that are already apart where they are', () => {
        expect(spreadMarkers([], [{ x: 0, y: 0, r: 10 }, { x: 100, y: 0, r: 10 }])).toEqual([
            { x: 0, y: 0 },
            { x: 0, y: 0 },
        ]);
    });

    it('pushes a marker straight out from a fixed one it overlaps', () => {
        const [offset] = spreadMarkers([{ x: 0, y: 0, r: 18 }], [{ x: 10, y: 0, r: 12 }]);

        expect(offset.y).toBeCloseTo(0);
        expect(10 + offset.x).toBeCloseTo(32); // 18 + 12 + 2
    });

    it('separates a stack of markers on the same spot', () => {
        const markers = [0, 1, 2, 3].map(() => ({ x: 50, y: 50, r: 12 }));
        const placed = spreadMarkers([{ x: 50, y: 50, r: 18 }], markers).map((o, i) => moved(markers[i], o));

        for (const [i, a] of placed.entries()) {
            expect(overlaps(a, { x: 50, y: 50, r: 18 })).toBe(false);
            for (const b of placed.slice(i + 1)) expect(overlaps(a, b)).toBe(false);
        }
    });
});
