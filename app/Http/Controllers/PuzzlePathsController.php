<?php

namespace App\Http\Controllers;

use App\Game\GuessPaths;
use App\Http\Middleware\EnsurePlayerToken;
use App\Models\DailyAnswer;
use App\Models\Game;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The endgame map: this player's guesses, the answer, and other players'
 * anonymous paths. Only for a player whose own game is over, since the
 * answer's location is in it.
 */
class PuzzlePathsController extends Controller
{
    public function __invoke(Request $request, GuessPaths $paths, int $number): JsonResponse
    {
        $puzzle = DailyAnswer::where('puzzle_number', $number)->firstOrFail();

        $game = Game::where('player_token', EnsurePlayerToken::token($request))
            ->where('daily_answer_id', $puzzle->id)
            ->first();

        abort_unless($game && GuessPaths::isFinished($game), 403, 'Finish the puzzle to see the map.');

        $answer = $puzzle->street;

        return response()->json([
            'answer' => [
                'name' => $answer->display_name,
                'lat' => $answer->lat,
                'lng' => $answer->lng,
            ],
            'mine' => $paths->mine($game),
            'others' => $paths->others($puzzle, $game),
        ]);
    }
}
