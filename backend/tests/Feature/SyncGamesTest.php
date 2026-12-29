<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class SyncGamesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    /** Mismo formato que devuelve ESPN; cada prueba cambia lo que necesita. */
    private function event(array $o = []): array
    {
        $o += ['id' => '401', 'date' => '2027-01-16T21:30Z', 'away' => 'LAR', 'home' => 'WSH', 'as' => '0', 'hs' => '0', 'state' => 'pre', 'valid' => true];

        return [
            'id' => $o['id'], 'date' => $o['date'],
            'status' => ['type' => ['state' => $o['state'], 'completed' => $o['state'] === 'post']],
            'competitions' => [['timeValid' => $o['valid'], 'competitors' => [
                ['homeAway' => 'home', 'score' => $o['hs'], 'team' => ['abbreviation' => $o['home']]],
                ['homeAway' => 'away', 'score' => $o['as'], 'team' => ['abbreviation' => $o['away']]],
            ]]],
        ];
    }

    private array $wildCard = [];

    private function sync(array $events, string $args = ''): void
    {
        $this->wildCard = $events;
        $this->artisan(trim("quiniela:marcadores $args"))->assertSuccessful();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-12 12:00:00');
        Http::preventStrayRequests();
        Http::fake(fn ($request) => Http::response(['events' => $request['week'] == 1 ? $this->wildCard : []]));
    }

    public function test_importa_solo_partidos_con_equipos_y_hora_definidos_y_no_duplica(): void
    {
        $events = [
            $this->event(),
            $this->event(['id' => '402', 'away' => 'TBD', 'home' => 'TBD', 'valid' => false]),
            $this->event(['id' => '403', 'away' => 'KC', 'home' => 'BUF', 'valid' => false]),
        ];
        $this->sync($events);
        $this->sync($events);

        $game = Game::with('homeTeam')->sole();
        $this->assertSame('WAS', $game->homeTeam->abbreviation);
        $this->assertSame('2027-01-16T21:30:00Z', $game->starts_at->toIso8601ZuluString());
        $this->assertNull($game->away_score);
        Http::assertSent(fn ($r) => $r['dates'] == 2026 && $r['seasontype'] == 3 && $r['week'] == 5);
    }

    public function test_sigue_el_partido_en_vivo_hasta_el_final_y_no_retrocede(): void
    {
        $this->sync([$this->event()]);
        Http::assertSentCount(4);
        $this->sync([$this->event()], '--live');
        Http::assertSentCount(4); // nada en juego: ni una consulta

        $this->travelTo('2027-01-16 22:00:00');
        $this->sync([$this->event(['state' => 'in', 'as' => '7', 'hs' => '3'])], '--live');
        Http::assertSentCount(5);
        $this->assertSame([GameStatus::Live, 7, 3], [Game::sole()->status, Game::sole()->away_score, Game::sole()->home_score]);

        $this->sync([$this->event(['state' => 'post', 'as' => '24', 'hs' => '20'])], '--live');
        $this->assertSame(Game::sole()->away_team_id, Game::sole()->winnerTeamId());

        $this->sync([$this->event(['state' => 'in', 'as' => '21', 'hs' => '20'])]);
        $this->assertSame([GameStatus::Final, 24], [Game::sole()->status, Game::sole()->away_score]);
    }

    public function test_un_partido_cerrado_no_se_reabre_aunque_lo_pospongan(): void
    {
        $this->sync([$this->event()]);
        $this->sync([$this->event(['date' => '2027-01-16T20:00Z'])]);
        $this->assertSame('20:00', Game::sole()->starts_at->format('H:i'));

        $this->travelTo('2027-01-16 20:30:00');
        $this->sync([$this->event(['date' => '2027-01-18T20:00Z'])]);
        $this->assertTrue(Game::sole()->isLocked());
    }

    public function test_lo_capturado_a_mano_manda_hasta_volver_a_automatico(): void
    {
        $admin = User::create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'password']);
        $admin->forceFill(['is_admin' => true])->save();
        $this->sync([$this->event()]);
        $id = Game::sole()->id;
        $this->actingAs($admin)->patchJson("/api/admin/games/$id", ['status' => 'final', 'away_score' => 10, 'home_score' => 14])
            ->assertOk()->assertJsonPath('data.auto_sync', false);

        $this->wildCard = [$this->event(['state' => 'post', 'as' => '13', 'hs' => '14'])];
        $this->postJson('/api/admin/games/sync')->assertOk()->assertJsonPath('data.changed', 0);
        $this->patchJson("/api/admin/games/$id", ['auto_sync' => true])->assertOk();
        $this->postJson('/api/admin/games/sync')->assertOk()->assertJsonPath('data.changed', 1);
        $this->assertSame(13, Game::sole()->away_score);
    }

    public function test_si_el_proveedor_falla_avisa_y_no_toca_nada(): void
    {
        Sleep::fake();
        $this->sync([$this->event()]);
        $this->app->forgetInstance(\Illuminate\Http\Client\Factory::class);
        Http::clearResolvedInstances();
        Http::fake(fn () => Http::response('ups', 500));
        $this->artisan('quiniela:marcadores')->assertFailed();
        $this->assertSame(1, Game::count());
    }
}
