<?php

namespace Tests\Feature;

use App\Enums\RoundKind;
use App\Models\Game;
use App\Models\Pool;
use App\Models\Round;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class QuinielaTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function user(string $name): User
    {
        return User::create(['name' => $name, 'email' => strtolower($name).'@example.com', 'password' => 'password']);
    }

    private function game(RoundKind $kind = RoundKind::WildCard, string $away = 'KC', string $home = 'BUF'): Game
    {
        return Game::create([
            'round_id' => Round::where('kind', $kind)->firstOrFail()->id,
            'away_team_id' => Team::where('abbreviation', $away)->value('id'),
            'home_team_id' => Team::where('abbreviation', $home)->value('id'),
            'starts_at' => now()->addDay(),
        ]);
    }

    private function admin(): User
    {
        $admin = User::firstWhere('email', 'admin@example.com') ?? $this->user('Admin');
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    /** El admin crea la quiniela y $manager acepta su link de responsable. */
    private function pool(User $manager, array $points = []): Pool
    {
        $data = $this->actingAs($this->admin())
            ->postJson('/api/admin/pools', ['name' => 'Oficina'] + ($points ? ['round_points' => $points] : []))
            ->assertCreated()->json('data');
        $this->actingAs($manager)->postJson("/api/invitations/{$data['manager_token']}/accept")->assertOk();

        return Pool::findOrFail($data['id']);
    }

    private function join(Pool $pool, User $user): void
    {
        $this->actingAs($user)->postJson("/api/invitations/{$pool->invite_token}/accept")->assertOk();
    }

    private function pick(Pool $pool, User $user, Game $game, int $teamId)
    {
        return $this->actingAs($user)->putJson("/api/pools/{$pool->id}/games/{$game->id}/pick", ['team_id' => $teamId]);
    }

    public function test_participante_nuevo_define_su_contrasena_desde_el_link(): void
    {
        $pool = $this->pool($this->user('Ana'));
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $spa = ['Referer' => 'http://localhost:5173'];
        config(['sanctum.stateful' => ['localhost:5173']]);
        $url = "/api/invitations/{$pool->invite_token}";

        $this->getJson('/api/invitations/no-existe')->assertNotFound();
        $this->getJson($url)->assertOk()->assertExactJson(['data' => [
            'pool_name' => 'Oficina', 'role' => 'participant', 'manager_name' => 'Ana',
        ]]);
        $body = ['name' => 'Beto', 'email' => 'beto@example.com', 'password' => 'secreto123', 'is_admin' => true];
        $this->postJson("$url/register", $body, $spa)->assertOk()
            ->assertJsonPath('data.can_manage', false)->assertJsonMissingPath('data.invite_token');
        $this->getJson("/api/pools/{$pool->id}/home", $spa)->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me', $spa)->assertOk()->assertJsonPath('data.is_admin', false);
        $this->postJson('/api/logout', [], $spa)->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me', $spa)->assertUnauthorized();
        $this->postJson("$url/register", $body, $spa)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/login', ['email' => 'beto@example.com', 'password' => 'mal'], $spa)->assertUnprocessable();
        $this->postJson('/api/login', ['email' => 'Beto@example.com', 'password' => 'secreto123'], $spa)->assertOk();
    }

    public function test_link_de_responsable_sirve_una_vez_y_solo_el_admin_crea_quinielas(): void
    {
        [$ana, $beto] = [$this->user('Ana'), $this->user('Beto')];
        $this->actingAs($ana)->postJson('/api/admin/pools', ['name' => 'X'])->assertForbidden();

        $data = $this->actingAs($this->admin())->postJson('/api/admin/pools', ['name' => 'X'])->assertCreated()->json('data');
        $link = "/api/invitations/{$data['manager_token']}";
        $this->getJson($link)->assertJsonPath('data.role', 'manager');
        $this->actingAs($ana)->postJson("$link/accept")->assertOk()->assertJsonPath('data.can_manage', true);
        $this->actingAs($beto)->postJson("$link/accept")->assertNotFound();
        $this->assertSame($ana->id, Pool::find($data['id'])->manager_id);
    }

    public function test_solo_participantes_ven_la_quiniela_y_unirse_dos_veces_no_duplica(): void
    {
        [$ana, $beto] = [$this->user('Ana'), $this->user('Beto')];
        $pool = $this->pool($ana);

        foreach (['', '/games', '/home', '/members'] as $path) {
            $this->actingAs($beto)->getJson("/api/pools/{$pool->id}{$path}")->assertNotFound();
        }
        $this->join($pool, $beto);
        $this->join($pool, $beto);
        $this->assertSame(2, $pool->members()->count());
        $this->getJson("/api/pools/{$pool->id}")->assertOk()->assertJsonMissingPath('data.invite_token');
    }

    public function test_responsable_saca_participantes_y_renueva_el_link(): void
    {
        [$ana, $beto] = [$this->user('Ana'), $this->user('Beto')];
        $pool = $this->pool($ana);
        $this->join($pool, $beto);
        $member = fn (User $user) => "/api/pools/{$pool->id}/members/".$pool->members()->where('user_id', $user->id)->value('id');

        $this->actingAs($beto)->getJson("/api/pools/{$pool->id}/members")->assertNotFound();
        $this->deleteJson($member($ana))->assertNotFound();
        $this->postJson("/api/pools/{$pool->id}/invite")->assertNotFound();

        $this->actingAs($ana)->getJson("/api/pools/{$pool->id}/members")->assertJsonCount(2, 'data');
        $this->deleteJson($member($ana))->assertUnprocessable();
        $this->postJson("/api/pools/{$pool->id}/invite")->assertOk();
        $this->deleteJson($member($beto))->assertNoContent();
        $this->actingAs($beto)->postJson("/api/invitations/{$pool->invite_token}/accept")->assertNotFound();

        // Un miembro de otra quiniela no se puede sacar desde esta.
        $other = $this->pool($beto);
        $id = $other->members()->value('id');
        $this->actingAs($ana)->deleteJson("/api/pools/{$pool->id}/members/{$id}")->assertNotFound();
    }

    public function test_inicio_muestra_ultimos_resultados_y_quien_acerto_solo_de_esta_quiniela(): void
    {
        [$ana, $beto, $carla] = [$this->user('Ana'), $this->user('Beto'), $this->user('Carla')];
        $pool = $this->pool($ana);
        $this->join($pool, $beto);
        $other = $this->pool($carla);
        $game = $this->game();
        $this->game(RoundKind::WildCard, 'DAL', 'GB'); // sin terminar: no aparece

        $this->pick($pool, $ana, $game, $game->home_team_id)->assertOk();
        $this->pick($pool, $beto, $game, $game->away_team_id)->assertOk();
        $this->pick($other, $carla, $game, $game->home_team_id)->assertOk();
        $game->update(['status' => 'final', 'away_score' => 17, 'home_score' => 24]);

        $this->actingAs($beto)->getJson("/api/pools/{$pool->id}/home")->assertOk()
            ->assertJsonCount(1, 'data.recent_results')
            ->assertJsonPath('data.recent_results.0.winner_team_id', $game->home_team_id)
            ->assertJsonPath('data.recent_results.0.hits', ['Ana'])
            ->assertJsonPath('data.standings.0.name', 'Ana');
    }

    public function test_el_pick_se_puede_cambiar_hasta_la_medianoche_anterior(): void
    {
        $ana = $this->user('Ana');
        $pool = $this->pool($ana);
        $game = $this->game();

        $this->pick($pool, $ana, $game, $game->home_team_id)->assertOk();
        $this->pick($pool, $ana, $game, $game->away_team_id)->assertOk();
        $this->assertDatabaseCount('picks', 1);

        $this->pick($pool, $ana, $game, Team::where('abbreviation', 'DAL')->value('id'))->assertUnprocessable();

        // Sábado 19:15 en el centro de México ya es domingo en UTC: cuenta el día local.
        $this->travelTo('2027-01-13 12:00:00');
        $game->update(['starts_at' => '2027-01-17 01:15:00']);
        $this->getJson("/api/pools/{$pool->id}/games")->assertJsonPath('data.rounds.0.games.0.closes_at', '2027-01-16T06:00:00Z');
        $this->travelTo('2027-01-16 05:59:59');
        $this->pick($pool, $ana, $game, $game->away_team_id)->assertOk();
        $this->travelTo('2027-01-16 06:00:00');
        $this->pick($pool, $ana, $game, $game->home_team_id)->assertUnprocessable();
        $this->assertDatabaseHas('picks', ['team_id' => $game->away_team_id]);
    }

    public function test_los_picks_ajenos_son_secretos_hasta_el_cierre(): void
    {
        [$ana, $beto] = [$this->user('Ana'), $this->user('Beto')];
        $pool = $this->pool($ana);
        $this->join($pool, $beto);
        $game = $this->game();
        $this->pick($pool, $ana, $game, $game->home_team_id);

        $url = "/api/pools/{$pool->id}/games/{$game->id}/picks";
        $this->actingAs($beto)->getJson($url)->assertForbidden();
        $this->travelTo($game->closesAt());
        $this->getJson($url)->assertOk()->assertExactJson(['data' => [['name' => 'Ana', 'team_id' => $game->home_team_id]]]);
    }

    public function test_una_ronda_con_cero_puntos_no_forma_parte_de_la_quiniela(): void
    {
        $ana = $this->user('Ana');
        $pool = $this->pool($ana, ['wild_card' => 0]);
        $game = $this->game();

        $this->pick($pool, $ana, $game, $game->home_team_id)->assertNotFound();
        $this->getJson("/api/pools/{$pool->id}/games")->assertJsonCount(3, 'data.rounds');
    }

    public function test_tabla_puntos_por_ronda_empates_y_correccion_de_marcador(): void
    {
        [$ana, $beto, $carla] = [$this->user('Ana'), $this->user('Beto'), $this->user('Carla')];
        $pool = $this->pool($ana);
        $this->join($pool, $beto);
        $this->join($pool, $carla);
        $wild = $this->game();
        $super = $this->game(RoundKind::SuperBowl, 'KC', 'PHI');

        $this->pick($pool, $ana, $wild, $wild->home_team_id);
        $this->pick($pool, $ana, $super, $super->home_team_id);
        $this->pick($pool, $beto, $wild, $wild->home_team_id);
        $this->pick($pool, $beto, $super, $super->home_team_id);
        $this->pick($pool, $carla, $wild, $wild->away_team_id);

        $table = fn () => collect($this->actingAs($ana)->getJson("/api/pools/{$pool->id}/home")->assertOk()->json('data.standings'))
            ->map(fn ($r) => [$r['rank'], $r['name'], $r['points']])->all();

        $wild->update(['status' => 'final', 'away_score' => 10, 'home_score' => 20]);
        $this->assertSame([[1, 'Ana', 1], [1, 'Beto', 1], [3, 'Carla', 0]], $table());

        $super->update(['status' => 'final', 'away_score' => 20, 'home_score' => 24]);
        $this->assertSame([[1, 'Ana', 11], [1, 'Beto', 11], [3, 'Carla', 0]], $table());

        $wild->update(['away_score' => 21]);
        $this->assertSame([[1, 'Ana', 10], [1, 'Beto', 10], [3, 'Carla', 1]], $table());
    }

    public function test_solo_admin_carga_partidos_y_en_playoffs_no_hay_empate(): void
    {
        $ana = $this->user('Ana');
        $payload = [
            'round_id' => Round::where('kind', RoundKind::WildCard)->value('id'),
            'away_team_id' => Team::where('abbreviation', 'KC')->value('id'),
            'home_team_id' => Team::where('abbreviation', 'BUF')->value('id'),
            'starts_at' => '2027-01-16T16:30:00-05:00',
        ];
        $this->actingAs($ana)->postJson('/api/admin/games', $payload)->assertForbidden();

        $this->artisan('quiniela:admin', ['email' => 'ana@example.com'])->assertSuccessful();
        $id = $this->actingAs($ana->fresh())->postJson('/api/admin/games', $payload)
            ->assertCreated()->assertJsonPath('data.starts_at', '2027-01-16T21:30:00Z')->json('data.id');

        $this->patchJson("/api/admin/games/{$id}", ['status' => 'final'])->assertUnprocessable();
        $this->patchJson("/api/admin/games/{$id}", ['status' => 'final', 'away_score' => 7, 'home_score' => 7])->assertUnprocessable();
        $this->patchJson("/api/admin/games/{$id}", ['status' => 'final', 'away_score' => 7, 'home_score' => 10])
            ->assertOk()->assertJsonPath('data.winner_team_id', $payload['home_team_id']);

        $pool = $this->pool($ana->fresh());
        $pool->members()->first()->picks()->create(['game_id' => $id, 'team_id' => $payload['home_team_id']]);
        $this->deleteJson("/api/admin/games/{$id}")->assertUnprocessable();
    }

    public function test_depositos_y_deuda_por_partido(): void
    {
        [$ana, $beto] = [$this->user('Ana'), $this->user('Beto')];
        $pool = $this->pool($ana);
        $pool->update(['fee_type' => 'per_game', 'fee_cents' => 5000]);
        $this->join($pool, $beto);
        foreach ([['KC', 'BUF'], ['DAL', 'GB'], ['SF', 'SEA']] as [$away, $home]) {
            $game = $this->game(RoundKind::WildCard, $away, $home);
            $this->pick($pool, $beto, $game, $game->home_team_id)->assertOk();
        }
        $member = $pool->members()->where('user_id', $beto->id)->first();
        $url = "/api/pools/{$pool->id}/members/{$member->id}";
        $balance = fn () => collect($this->actingAs($beto)->getJson("/api/pools/{$pool->id}/home")->json('data.standings'))
            ->firstWhere('name', 'Beto')['balance'];

        $this->assertSame([15000, 3], [$balance()['debt_cents'], $balance()['debt_games']]);
        $this->actingAs($beto)->postJson("$url/deposits", ['amount_cents' => 5000])->assertNotFound();

        $id = $this->actingAs($ana)->postJson("$url/deposits", ['amount_cents' => 7000])->assertCreated()->json('data.id');
        $this->assertSame([7000, 8000, 2], [$balance()['deposited_cents'], $balance()['debt_cents'], $balance()['debt_games']]);
        $this->actingAs($ana)->deleteJson($url)->assertUnprocessable();
        $this->postJson("$url/deposits", ['amount_cents' => 10000])->assertCreated();
        $this->assertSame([0, 2000, 0], [$balance()['debt_cents'], $balance()['credit_cents'], $balance()['debt_games']]);

        $this->actingAs($ana)->deleteJson("/api/pools/{$pool->id}/deposits/{$id}")->assertNoContent();
        $this->assertSame(5000, $balance()['debt_cents']);
        $this->actingAs($this->admin())->deleteJson("/api/admin/pools/{$pool->id}")->assertUnprocessable();
    }

    public function test_crear_quiniela_con_cuota_unica_y_borrarla_sin_actividad(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/api/admin/pools', ['name' => 'X', 'fee_type' => 'flat'])->assertUnprocessable();
        $id = $this->postJson('/api/admin/pools', ['name' => 'X', 'fee_type' => 'flat', 'fee_cents' => 20000])->assertCreated()->json('data.id');
        $this->join(Pool::find($id), $this->user('Ana'));
        $this->getJson("/api/pools/{$id}/home")->assertJsonPath('data.standings.0.balance.debt_cents', 20000);
        $this->actingAs($this->admin())->deleteJson("/api/admin/pools/{$id}")->assertNoContent();
    }

    public function test_recuperar_contrasena(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $this->postJson('/api/forgot-password', ['email' => 'nadie@example.com'])->assertNoContent();
        Notification::assertNothingSent();
        $this->postJson('/api/forgot-password', ['email' => 'Admin@example.com'])->assertNoContent();

        $token = null;
        Notification::assertSentTo($admin, ResetPassword::class, function ($notification) use ($admin, &$token) {
            $token = $notification->token;
            $this->assertStringStartsWith('http://localhost:5173/restablecer/', $notification->toMail($admin)->actionUrl);

            return true;
        });
        $body = ['token' => $token, 'email' => 'admin@example.com', 'password' => 'nueva-clave'];
        $this->postJson('/api/reset-password', ['token' => 'falso'] + $body)->assertUnprocessable();
        $this->postJson('/api/reset-password', $body)->assertNoContent();
        $this->postJson('/api/reset-password', $body)->assertUnprocessable();
        $this->assertTrue(Hash::check('nueva-clave', $admin->fresh()->password));
    }

    public function test_limite_de_intentos_es_por_cuenta_y_no_bloquea_a_la_red(): void
    {
        $this->user('Ana');
        $spa = ['Referer' => 'http://localhost:5173'];
        config(['sanctum.stateful' => ['localhost:5173']]);
        $bad = ['email' => 'otro@example.com', 'password' => 'mal'];
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', $bad, $spa)->assertUnprocessable();
        }
        $this->postJson('/api/login', $bad, $spa)->assertTooManyRequests();
        $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'password'], $spa)->assertOk();
        $this->postJson('/api/forgot-password', $bad, $spa)->assertNoContent();
    }

    public function test_un_partido_cerrado_no_se_reabre_desde_administracion(): void
    {
        $game = $this->game();
        $url = "/api/admin/games/{$game->id}";
        $this->actingAs($this->admin())->patchJson($url, ['status' => 'live'])->assertOk();
        $this->patchJson($url, ['status' => 'scheduled'])->assertUnprocessable();
        $this->assertTrue($game->fresh()->isLocked());
    }

    /** @return ?array<string, mixed> */
    private function prizes(Pool $pool, User $user): ?array
    {
        return $this->actingAs($user)->getJson("/api/pools/{$pool->id}/home")->assertOk()->json('data.prizes');
    }

    private function amounts(array $winners): array
    {
        return array_column($winners, 'amount_cents', 'name');
    }

    public function test_premios_por_ronda_bolsa_final_y_empates(): void
    {
        $users = array_map($this->user(...), ['Ana', 'Beto', 'Carla', 'Diego']);
        [$ana, $beto, $carla, $diego] = $users;
        $pool = $this->pool($ana);
        $pool->update(['fee_type' => 'flat', 'fee_cents' => 65000, 'round_prize_cents' => 50000]);
        foreach ([$beto, $carla, $diego] as $user) {
            $this->join($pool, $user);
        }

        // Bolsa 4 x $650 = $2,600, menos 3 rondas de $500 = $1,100.
        $prizes = $this->prizes($pool, $ana);
        $this->assertSame([260000, 260000, 110000], [$prizes['pot_cents'], $prizes['unpaid_cents'], $prizes['final']['prize_cents']]);
        $this->assertCount(3, $prizes['rounds']);
        $this->assertSame([], $prizes['final']['winners']);

        $games = [];
        foreach ([['KC', 'BUF'], ['DAL', 'GB'], ['SF', 'SEA'], ['LAR', 'TB'], ['BAL', 'PIT'], ['HOU', 'DEN']] as [$away, $home]) {
            $games[] = $this->game(RoundKind::WildCard, $away, $home);
        }
        // Aciertos: Ana 3, Beto 2, Carla 1, Diego 1.
        foreach ([3, 2, 1, 1] as $i => $hits) {
            foreach ($games as $g => $game) {
                $this->pick($pool, $users[$i], $game, $g < $hits ? $game->home_team_id : $game->away_team_id)->assertOk();
            }
        }
        $finish = fn (Game $game) => $game->update(['status' => 'final', 'away_score' => 3, 'home_score' => 7]);
        array_map($finish, array_slice($games, 0, 5));
        $this->assertFalse($this->prizes($pool, $ana)['rounds'][0]['complete']);
        $finish($games[5]);

        $prizes = $this->prizes($pool, $ana);
        $this->assertTrue($prizes['rounds'][0]['complete']);
        $this->assertSame(['Ana' => 50000], $this->amounts($prizes['rounds'][0]['winners']));
        $this->assertFalse($prizes['final']['complete']);
        $this->assertSame(['Ana' => 77000, 'Beto' => 33000], $this->amounts($prizes['final']['winners'])); // 70 / 30

        // Beto queda igual que Carla y Diego: empate de tres en segundo lugar, 30% entre los tres.
        $pool->members()->where('user_id', $beto->id)->first()->picks()->where('game_id', $games[1]->id)->update(['team_id' => $games[1]->away_team_id]);
        $this->assertSame(['Ana' => 77000, 'Beto' => 11000, 'Carla' => 11000, 'Diego' => 11000], $this->amounts($this->prizes($pool, $ana)['final']['winners']));

        // Ana también baja a 1: empatan los cuatro en primero y se reparten todo.
        $pool->members()->where('user_id', $ana->id)->first()->picks()->whereIn('game_id', [$games[1]->id, $games[2]->id])->get()
            ->each(fn ($pick) => $pick->update(['team_id' => Game::find($pick->game_id)->away_team_id]));
        $prizes = $this->prizes($pool, $ana);
        $this->assertSame(array_fill_keys(['Ana', 'Beto', 'Carla', 'Diego'], 12500), $this->amounts($prizes['rounds'][0]['winners']));
        $this->assertSame(array_fill_keys(['Ana', 'Beto', 'Carla', 'Diego'], 27500), $this->amounts($prizes['final']['winners']));
    }

    public function test_reparto_exacto_ronda_sin_ganador_y_quiniela_sin_costo(): void
    {
        $users = array_map($this->user(...), ['Ana', 'Beto', 'Carla']);
        $pool = $this->pool($users[0], ['wild_card' => 0, 'divisional' => 0]);
        $this->assertNull($this->prizes($pool, $users[0]));
        $pool->update(['fee_type' => 'flat', 'fee_cents' => 65000, 'round_prize_cents' => 50000]);
        $this->join($pool, $users[1]);
        $this->join($pool, $users[2]);

        $games = [$this->game(RoundKind::Conference), $this->game(RoundKind::Conference, 'DAL', 'GB')];
        foreach ($users as $user) {
            $this->pick($pool, $user, $games[0], $games[0]->home_team_id)->assertOk();
        }
        foreach ($games as $game) {
            $game->update(['status' => 'final', 'away_score' => 3, 'home_score' => 7]);
        }
        // $500 entre tres: los centavos cuadran.
        $this->assertSame([16667, 16667, 16666], array_values($this->amounts($this->prizes($pool, $users[0])['rounds'][0]['winners'])));

        // Nadie acierta: el premio de la ronda pasa a la bolsa final.
        $games[0]->update(['away_score' => 10]);
        $prizes = $this->prizes($pool, $users[0]);
        $this->assertSame([[], 195000], [$prizes['rounds'][0]['winners'], $prizes['final']['prize_cents']]);
    }

    public function test_crear_quiniela_guarda_el_premio_por_ronda_y_los_puntos_del_reglamento(): void
    {
        $this->actingAs($this->admin())->postJson('/api/admin/pools', [
            'name' => 'X', 'fee_type' => 'flat', 'fee_cents' => 65000, 'round_prize_cents' => 50000,
        ])->assertCreated()->assertJsonPath('data.round_prize_cents', 50000)->assertJsonPath('data.round_points', [
            'regular' => 0, 'wild_card' => 1, 'divisional' => 2, 'conference' => 5, 'super_bowl' => 10,
        ]);
    }
}
