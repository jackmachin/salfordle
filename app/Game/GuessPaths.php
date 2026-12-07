<?php

namespace App\Game;

use App\Models\DailyAnswer;
use App\Models\Game;
use App\Models\Guess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * The routes players took through a puzzle, for the endgame map. Each path is
 * the street centroids of a game's guesses in order.
 */
class GuessPaths
{
    /** Games that are over: solved, or out of guesses. */
    public static function finished(Builder $games): Builder
    {
        return $games->where(fn ($q) => $q
            ->whereNotNull('solved_at')
            ->orWhere('guess_count', '>=', Scorer::MAX_GUESSES));
    }

    public static function isFinished(Game $game): bool
    {
        return $game->solved_at !== null || $game->guess_count >= Scorer::MAX_GUESSES;
    }

    /** @return list<array{guess_number: int, name: string, lat: float, lng: float}> */
    public function mine(Game $game): array
    {
        return $game->guesses()->with('street')->get()
            ->map(fn (Guess $g) => [
                'guess_number' => $g->guess_number,
                'name' => $g->street->display_name,
                'lat' => $g->street->lat,
                'lng' => $g->street->lng,
            ])
            ->all();
    }

    /**
     * Other finished games' paths as bare [lat, lng] lists: nothing that identifies
     * a game or player. Empty when too few games have been finished for anonymity.
     *
     * @return list<list<array{0: float, 1: float}>>
     */
    public function others(DailyAnswer $puzzle, Game $exclude): array
    {
        $config = config('streetle.paths');

        $others = collect($this->sample($puzzle))->except($exclude->id);

        // The minimum counts the requester's own game, which is always finished by now.
        if ($others->count() + 1 < $config['min_games']) {
            return [];
        }

        return $others->take($config['others_cap'])->values()->all();
    }

    /**
     * A cached random sample of finished games, keyed by game id. One more than the cap,
     * so there are still enough once the requester's own game is taken out. When there
     * are no more finished games than that, the sample is all of them, so the
     * minimum-count check in others() stays exact.
     *
     * @return array<int, list<array{0: float, 1: float}>>
     */
    private function sample(DailyAnswer $puzzle): array
    {
        $config = config('streetle.paths');

        // The street is in the key so a rerolled puzzle doesn't serve the old answer's paths.
        $key = "streetle:paths:{$puzzle->id}:{$puzzle->street_id}";

        return Cache::remember($key, $config['cache_seconds'], function () use ($puzzle, $config) {
            $ids = self::finished(Game::where('daily_answer_id', $puzzle->id))
                ->inRandomOrder()
                ->limit($config['others_cap'] + 1)
                ->pluck('id');

            $paths = Guess::query()
                ->join('streets', 'streets.id', '=', 'guesses.street_id')
                ->whereIn('guesses.game_id', $ids)
                ->orderBy('guesses.game_id')
                ->orderBy('guesses.guess_number')
                ->get(['guesses.game_id', 'streets.lat', 'streets.lng'])
                ->groupBy('game_id')
                ->map(fn ($guesses) => $guesses
                    ->map(fn ($g) => [(float) $g->lat, (float) $g->lng])
                    ->all());

            // Back into the random order: grouping came out sorted by id.
            return $ids->filter(fn ($id) => $paths->has($id))
                ->mapWithKeys(fn ($id) => [$id => $paths[$id]])
                ->all();
        });
    }
}
