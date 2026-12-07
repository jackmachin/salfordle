import { importLibrary, setOptions } from '@googlemaps/js-api-loader';
import { useEffect, useRef } from 'react';
import type { PuzzlePaths } from '../api';
import { spreadMarkers, type Disc } from '../spread';

export type MapConfig = { key: string; map_id: string };
export type PathsMapProps = { paths: PuzzlePaths; config: MapConfig };

const ACCENT = '#059669'; // emerald-600, as used for wins and buttons
// Clear of the accent green and the answer's red, so yours and the target stay distinct.
const OTHERS_PALETTE = ['#2563eb', '#9333ea', '#ea580c', '#db2777', '#0891b2', '#ca8a04'];
const GUESS_RADIUS = 13; // 24px marker plus its white ring
const TARGET_RADIUS = 19;
const MAX_FIT_ZOOM = 16; // a one-guess win would otherwise zoom right in

let optionsSet = false;

/** Loads the Maps JavaScript API. Resolves once google.maps and its marker library are ready. */
export async function loadGoogleMaps(config: MapConfig): Promise<void> {
    if (!optionsSet) {
        setOptions({ key: config.key, v: 'weekly' });
        optionsSet = true;
    }

    await Promise.all([importLibrary('maps'), importLibrary('marker')]);
}

/** Advanced markers sit above their position; this centres them on it, plus any nudge. */
function place(el: HTMLElement, dx = 0, dy = 0): void {
    el.style.transform = `translate(${dx}px, calc(50% + ${dy}px))`;
}

// Smaller than yours, in the colour of that player's line.
function otherPin(n: number, color: string): HTMLElement {
    const el = document.createElement('div');
    el.className = 'flex size-4 items-center justify-center rounded-full text-[9px] leading-none font-bold text-white ring-1 ring-white';
    el.style.backgroundColor = color;
    el.textContent = String(n);
    place(el);
    return el;
}

function guessPin(n: number): HTMLElement {
    const el = document.createElement('div');
    el.className = 'flex size-6 items-center justify-center rounded-full bg-emerald-600 text-xs font-bold text-white shadow ring-2 ring-white';
    el.textContent = String(n);
    place(el);
    return el;
}

// A red bullseye, big enough that a winning guess's number sits inside it.
function targetPin(): HTMLElement {
    const el = document.createElement('div');
    el.className = 'flex size-9 items-center justify-center rounded-full border-[3px] border-red-600 bg-white/80 shadow';
    el.innerHTML = '<span class="size-2.5 rounded-full bg-red-600"></span>';
    place(el);
    return el;
}

export default function PathsMap({ paths, config }: PathsMapProps) {
    const container = useRef<HTMLDivElement>(null);
    // One map per mount: each new google.maps.Map is a billed map load, and StrictMode reruns effects.
    const mapRef = useRef<google.maps.Map | null>(null);

    useEffect(() => {
        const map = (mapRef.current ??= new google.maps.Map(container.current!, {
            mapId: config.map_id,
            // One finger scrolls the page on phones; two pan the map. Ctrl+scroll zooms on desktop.
            gestureHandling: 'cooperative',
            disableDefaultUI: true,
            zoomControl: true,
            clickableIcons: false,
        }));

        const { answer, mine, others } = paths;
        const line = mine.map((g) => ({ lat: g.lat, lng: g.lng }));
        const won = mine.length > 0 && mine[mine.length - 1].lat === answer.lat && mine[mine.length - 1].lng === answer.lng;

        const lines = [
            // Other players underneath. Nothing to click or hover, nothing that hints at who drew them.
            ...others.map(
                (path, i) =>
                    new google.maps.Polyline({
                        map,
                        path: path.map(([lat, lng]) => ({ lat, lng })),
                        clickable: false,
                        strokeColor: OTHERS_PALETTE[i % OTHERS_PALETTE.length],
                        strokeWeight: 3,
                        strokeOpacity: 0.9,
                        zIndex: 1,
                    }),
            ),
            // Yours on top. A white casing keeps it readable over busy streets and other paths.
            new google.maps.Polyline({ map, path: line, clickable: false, strokeColor: '#fff', strokeWeight: 9, strokeOpacity: 0.95, zIndex: 10 }),
            new google.maps.Polyline({ map, path: line, clickable: false, strokeColor: ACCENT, strokeWeight: 5, strokeOpacity: 1, zIndex: 11 }),
        ];

        // Their guess numbers, with no title or click. A solved path's last point is the answer,
        // already marked by the bullseye, so it gets no number.
        const othersMarkers = others.flatMap((path, i) =>
            path
                .map(([lat, lng], n) => ({ lat, lng, n: n + 1 }))
                .filter((p, n) => !(n === path.length - 1 && p.lat === answer.lat && p.lng === answer.lng))
                .map(
                    (p) =>
                        new google.maps.marker.AdvancedMarkerElement({
                            map,
                            position: { lat: p.lat, lng: p.lng },
                            content: otherPin(p.n, OTHERS_PALETTE[i % OTHERS_PALETTE.length]),
                            zIndex: 2,
                        }),
                ),
        );

        const target = new google.maps.marker.AdvancedMarkerElement({
            map,
            position: answer,
            content: targetPin(),
            title: `The answer: ${answer.name}`,
            zIndex: 1,
        });

        const guesses = mine.map(
            (g) =>
                new google.maps.marker.AdvancedMarkerElement({
                    map,
                    position: { lat: g.lat, lng: g.lng },
                    content: guessPin(g.guess_number),
                    title: `Guess ${g.guess_number}: ${g.name}`,
                    zIndex: 10 + g.guess_number,
                }),
        );

        // Nudge guesses that would cover each other (or the answer) apart on screen. The
        // winning guess stays put, inside the bullseye.
        function spread() {
            const projection = map.getProjection();
            const zoom = map.getZoom();
            if (!projection || zoom === undefined) return;

            const toScreen = (lat: number, lng: number, r: number): Disc => {
                const p = projection.fromLatLngToPoint({ lat, lng })!;
                return { x: p.x * 2 ** zoom, y: p.y * 2 ** zoom, r };
            };

            const movable = won ? mine.slice(0, -1) : mine;
            const offsets = spreadMarkers(
                [toScreen(answer.lat, answer.lng, TARGET_RADIUS)],
                movable.map((g) => toScreen(g.lat, g.lng, GUESS_RADIUS)),
            );

            offsets.forEach((o, i) => place(guesses[i].content as HTMLElement, o.x, o.y));
        }

        const idle = map.addListener('idle', spread);

        // Framed on your route only: someone else's wild first guess shouldn't zoom you out.
        const bounds = new google.maps.LatLngBounds();
        [...line, answer].forEach((p) => bounds.extend(p));
        map.fitBounds(bounds, 28);
        google.maps.event.addListenerOnce(map, 'idle', () => {
            if ((map.getZoom() ?? 0) > MAX_FIT_ZOOM) map.setZoom(MAX_FIT_ZOOM);
        });

        return () => {
            idle.remove();
            lines.forEach((l) => l.setMap(null));
            [target, ...guesses, ...othersMarkers].forEach((m) => (m.map = null));
        };
    }, [paths, config]);

    return (
        <div>
            <div ref={container} className="h-72 w-full sm:h-96" />

            <p className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 text-sm text-stone-600">
                <span className="flex items-center gap-1.5">
                    <span className="flex size-5 items-center justify-center rounded-full bg-emerald-600 text-[10px] font-bold text-white">1</span>
                    Your guesses, in order
                </span>
                <span className="flex items-center gap-1.5">
                    <span className="flex size-5 items-center justify-center rounded-full border-2 border-red-600">
                        <span className="size-1.5 rounded-full bg-red-600" />
                    </span>
                    {paths.answer.name}
                </span>
                {paths.others.length > 0 && (
                    <span className="flex items-center gap-1.5">
                        <svg aria-hidden="true" viewBox="0 0 20 12" className="h-3 w-5">
                            {OTHERS_PALETTE.slice(0, 3).map((color, i) => (
                                <line key={color} x1="0" y1={2 + i * 4} x2="20" y2={2 + i * 4} stroke={color} strokeWidth="2" />
                            ))}
                        </svg>
                        Other players today
                    </span>
                )}
            </p>
        </div>
    );
}
