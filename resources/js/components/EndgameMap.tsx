import { useEffect, useState, type ComponentType } from 'react';
import { api, type PuzzlePaths } from '../api';
import type { MapConfig, PathsMapProps } from './PathsMap';

declare global {
    interface Window {
        /** Google calls this when the key is rejected (e.g. a website restriction that doesn't match). */
        gm_authFailure?: () => void;
    }
}

/** Set by the page shell from the server's config; null when the map isn't set up. */
function readConfig(): MapConfig | null {
    try {
        return JSON.parse(document.getElementById('map-config')?.textContent ?? 'null');
    } catch {
        return null;
    }
}

type Loaded = { paths: PuzzlePaths; PathsMap: ComponentType<PathsMapProps> };

/**
 * The map of this player's guesses, shown once the game is over. Google Maps is only
 * downloaded here, alongside the path data, so it stays out of the main bundle. If
 * anything fails the rest of the endgame screen carries on without it.
 */
export default function EndgameMap({ puzzle }: { puzzle: number }) {
    const [config] = useState(readConfig);
    const [loaded, setLoaded] = useState<Loaded | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (!config) return;

        let current = true;
        setLoaded(null);
        setFailed(false);
        window.gm_authFailure = () => current && setFailed(true);

        Promise.all([
            api.paths(puzzle),
            import('./PathsMap').then(async (module) => {
                await module.loadGoogleMaps(config);
                return module.default;
            }),
        ])
            .then(([paths, PathsMap]) => current && setLoaded({ paths, PathsMap }))
            .catch(() => current && setFailed(true));

        return () => {
            current = false;
        };
    }, [puzzle, config]);

    if (!config) return null;

    return (
        <section aria-label="Map of your guesses" className="overflow-hidden rounded-xl bg-white shadow-sm">
            {loaded && !failed ? (
                <loaded.PathsMap paths={loaded.paths} config={config} />
            ) : (
                <div className="flex h-72 items-center justify-center p-6 text-center text-sm text-stone-500 sm:h-96">
                    {failed ? "The map isn't available right now." : 'Loading map…'}
                </div>
            )}
        </section>
    );
}
