<?php

namespace Tests\Feature;

use App\Game\DailyPuzzles;
use App\Models\DailyAnswer;
use App\Models\Game;
use App\Models\Street;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PuzzlePathsTest extends TestCase
{
    use RefreshDatabase;

    private DailyAnswer $puzzle;

    private ?string $token = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['streetle.game.first_puzzle_date' => now('Europe/London')->toDateString()]);
        config(['streetle.paths' => ['others_cap' => 30, 'min_games' => 3, 'cache_seconds' => 300]]);

        foreach (range(0, 8) as $i) {
            $name = chr(65 + $i).'name Road';
            Street::create([
                'name' => $name,
                'display_name' => $name,
                'ward' => 'Eccles',
                'postcode_district' => 'M5',
                'street_type' => 'Road',
                'first_letter' => chr(65 + $i),
                'lat' => 53.48 + $i * 0.004,
                'lng' => -2.29 + $i * 0.003,
                'length_m' => 200,
                'geometry' => ['type' => 'MultiLineString', 'coordinates' => []],
                'osm_way_ids' => [],
                'coverage_score' => 1,
                'pano_id' => "secret-pano-{$i}",
                'heading' => 90,
            ]);
        }

        $this->puzzle = app(DailyPuzzles::class)->today();
    }

    private function play(string $method, string $uri, array $data = []): TestResponse
    {
        $response = $this->token
            ? $this->withCredentials()->withCookie('player_token', $this->token)->json($method, $uri, $data)
            : $this->json($method, $uri, $data);

        $this->token ??= $response->getCookie('player_token')?->getValue();

        return $response;
    }

    private function wrongStreets(): array
    {
        return Street::whereKeyNot($this->puzzle->street_id)->pluck('id')->all();
    }

    private function paths(): TestResponse
    {
        return $this->play('GET', "/api/puzzles/{$this->puzzle->puzzle_number}/paths");
    }

    /** Another player's game, written straight to the database. */
    private function otherGame(array $streetIds, ?DailyAnswer $puzzle = null): Game
    {
        $puzzle ??= $this->puzzle;
        $solved = end($streetIds) === $puzzle->street_id;

        $game = Game::create([
            'player_token' => (string) Str::uuid(),
            'daily_answer_id' => $puzzle->id,
            'guess_count' => count($streetIds),
            'solved_at' => $solved ? now() : null,
        ]);

        foreach (array_values($streetIds) as $i => $id) {
            $game->guesses()->create([
                'street_id' => $id,
                'guess_number' => $i + 1,
                'distance_miles' => 1,
                'direction' => $id === $puzzle->street_id ? null : 'N',
                'ward_match' => false,
                'postcode_match' => false,
                'street_type_match' => false,
                'first_letter_match' => false,
            ]);
        }

        return $game;
    }

    private function otherWins(int $count): void
    {
        foreach (range(1, $count) as $i) {
            $this->otherGame([$this->wrongStreets()[$i % 8], $this->puzzle->street_id]);
        }
    }

    private function winMyGame(): void
    {
        $this->play('POST', '/api/guesses', ['street_id' => $this->wrongStreets()[0]])->assertOk();
        $this->play('POST', '/api/guesses', ['street_id' => $this->puzzle->street_id])->assertOk();
    }

    public function test_nothing_is_returned_before_the_players_game_is_over(): void
    {
        $this->otherWins(5);

        // No game at all yet.
        $response = $this->paths()->assertForbidden();
        $this->assertStringNotContainsString($this->puzzle->street->display_name, $response->getContent());

        // Part way through.
        $this->play('POST', '/api/guesses', ['street_id' => $this->wrongStreets()[0]])->assertOk();
        $response = $this->paths()->assertForbidden();
        $this->assertStringNotContainsString($this->puzzle->street->display_name, $response->getContent());
        $this->assertStringNotContainsString((string) $this->puzzle->street->lat, $response->getContent());
    }

    public function test_an_unknown_puzzle_is_not_found(): void
    {
        $this->play('GET', '/api/puzzles/999/paths')->assertNotFound();
    }

    public function test_a_won_game_gets_its_guesses_in_order_and_the_answer(): void
    {
        $this->winMyGame();
        $first = Street::find($this->wrongStreets()[0]);
        $answer = $this->puzzle->street;

        $this->paths()
            ->assertOk()
            ->assertExactJson([
                'answer' => ['name' => $answer->display_name, 'lat' => $answer->lat, 'lng' => $answer->lng],
                'mine' => [
                    ['guess_number' => 1, 'name' => $first->display_name, 'lat' => $first->lat, 'lng' => $first->lng],
                    ['guess_number' => 2, 'name' => $answer->display_name, 'lat' => $answer->lat, 'lng' => $answer->lng],
                ],
                'others' => [],
            ]);
    }

    public function test_a_lost_game_still_gets_the_map(): void
    {
        foreach (array_slice($this->wrongStreets(), 0, 6) as $id) {
            $this->play('POST', '/api/guesses', ['street_id' => $id])->assertOk();
        }

        $this->paths()
            ->assertOk()
            ->assertJsonCount(6, 'mine')
            ->assertJsonPath('answer.name', $this->puzzle->street->display_name);
    }

    public function test_others_are_bare_coordinate_paths_and_exclude_my_own_game(): void
    {
        $this->otherWins(3);
        $lost = $this->otherGame(array_slice($this->wrongStreets(), 0, 6)); // failed games count too
        $this->otherGame([$this->wrongStreets()[1]]); // still playing: left out
        $this->winMyGame();

        $response = $this->paths()->assertOk()->assertJsonCount(4, 'others');

        foreach ($response->json('others') as $path) {
            $this->assertTrue(array_is_list($path));
            foreach ($path as $point) {
                $this->assertTrue(array_is_list($point));
                $this->assertCount(2, $point);
                $this->assertIsFloat($point[0]);
                $this->assertIsFloat($point[1]);
            }
        }

        $lostPath = $lost->guesses()->with('street')->get()->map(fn ($g) => [$g->street->lat, $g->street->lng])->all();
        $this->assertContains($lostPath, $response->json('others'));

        // Mine is the only two-guess path ending [wrong 0, answer]; the others used wrong 1..3.
        $answer = $this->puzzle->street;
        $mine = Street::find($this->wrongStreets()[0]);
        $this->assertNotContains([[$mine->lat, $mine->lng], [$answer->lat, $answer->lng]], $response->json('others'));

        $body = $response->getContent();
        foreach (['player_token', 'game_id', 'user_id', 'solved_at', 'created_at', 'guess_count', 'Bname Road', $this->token] as $leak) {
            $this->assertStringNotContainsString($leak, json_encode($response->json('others')), "others leaks {$leak}");
        }
        $this->assertStringNotContainsString('secret-pano', $body);
    }

    public function test_others_are_empty_below_the_minimum(): void
    {
        // Two finished games today, mine included: one short of the minimum of 3.
        $this->otherWins(1);
        $this->winMyGame();

        $this->paths()->assertOk()->assertJsonPath('others', []);
    }

    public function test_the_minimum_counts_my_own_game(): void
    {
        // Three finished games today, mine included: enough to show the other two.
        $this->otherWins(2);
        $this->winMyGame();

        $this->paths()->assertOk()->assertJsonCount(2, 'others');
    }

    public function test_others_are_capped(): void
    {
        config(['streetle.paths.others_cap' => 4]);
        $this->otherWins(10);
        $this->winMyGame();

        $this->paths()->assertOk()->assertJsonCount(4, 'others');
    }

    public function test_my_game_is_excluded_even_when_it_lands_in_the_cached_sample(): void
    {
        // Cap 3, exactly 3 others: the sample of cap + 1 holds every game, mine included.
        config(['streetle.paths.others_cap' => 3]);
        $this->otherWins(3);
        $this->winMyGame();

        $this->paths()->assertOk()->assertJsonCount(3, 'others');
    }

    public function test_other_puzzles_games_are_left_out(): void
    {
        $tomorrow = app(DailyPuzzles::class)->forDate(app(DailyPuzzles::class)->todayDate()->addDay());
        $wrong = array_values(array_diff($this->wrongStreets(), [$tomorrow->street_id]));
        foreach (range(1, 5) as $i) {
            $this->otherGame([$wrong[$i], $tomorrow->street_id], $tomorrow);
        }
        $this->winMyGame();

        $this->paths()->assertOk()->assertJsonPath('others', []);
    }

    public function test_others_are_cached_but_mine_is_not(): void
    {
        $this->otherWins(3);
        $this->winMyGame();
        $this->paths()->assertOk()->assertJsonCount(3, 'others');

        $this->otherWins(3);

        $this->paths()->assertOk()->assertJsonCount(3, 'others')->assertJsonCount(2, 'mine');
    }
}
