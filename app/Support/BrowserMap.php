<?php

namespace App\Support;

/** What the endgame map needs in the browser: Google's public browser key and Map ID. */
class BrowserMap
{
    /** @return array{key: string, map_id: string}|null null when the map isn't set up */
    public static function config(): ?array
    {
        $key = config('services.google_maps.browser_key');
        $mapId = config('services.google_maps.map_id');

        return $key && $mapId ? ['key' => $key, 'map_id' => $mapId] : null;
    }
}
