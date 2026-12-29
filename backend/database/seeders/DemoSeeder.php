<?php

namespace Database\Seeders;

use App\Enums\RoundKind;
use App\Models\Game;
use App\Models\Pool;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Solo para probar en local: partidos INVENTADOS y cuentas con contraseña "password".
 * Uso: php artisan migrate:fresh --seed && php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder no se ejecuta en producción.');
        }

        $season = Season::current();
        $rounds = $season->rounds()->get()->keyBy(fn ($r) => $r->kind->value);
        $team = Team::query()->pluck('id', 'abbreviation');

        $game = fn (string $kind, string $away, string $home, $startsAt, array $extra = []) => Game::create([
            'round_id' => $rounds[$kind]->id,
            'away_team_id' => $team[$away],
            'home_team_id' => $team[$home],
            'starts_at' => $startsAt,
            ...$extra,
        ]);
        $final = fn (int $away, int $home) => ['status' => 'final', 'away_score' => $away, 'home_score' => $home];

        $games = [
            $game('wild_card', 'MIA', 'CLE', now()->subDays(3), $final(20, 27)),
            $game('wild_card', 'TEN', 'NYJ', now()->subDays(2), $final(31, 17)),
            $game('wild_card', 'ARI', 'NO', now()->subHour(), ['status' => 'live', 'away_score' => 10, 'home_score' => 7]),
            $game('wild_card', 'NYG', 'CAR', now()->addDay()->startOfHour()),
            $game('wild_card', 'LV', 'IND', now()->addDays(2)->startOfHour()),
            $game('wild_card', 'CHI', 'ATL', now()->addDays(2)->startOfHour()->addHours(4)),
        ];

        $users = collect(['Ana', 'Beto', 'Carla', 'Diego'])->map(fn (string $name) => User::create([
            'name' => $name,
            'email' => strtolower($name).'@example.com',
            'password' => 'password',
        ]));
        // Ana es la responsable; el administrador no participa.
        (new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password']))
            ->forceFill(['is_admin' => true])->save();

        $pool = Pool::create([
            'season_id' => $season->id,
            'manager_id' => $users[0]->id,
            'name' => 'Quiniela de la oficina',
            'invite_token' => Pool::newToken(),
            'fee_type' => 'per_game',
            'fee_cents' => 5000,
            'round_points' => RoundKind::defaultPointsMap(),
        ]);

        // 1 = eligió al local, 0 = al visitante; un renglón por persona.
        foreach ([[1, 0, 1], [1, 1, 0], [0, 0, 0], [0, 1, 1]] as $i => $choices) {
            $member = $pool->members()->create(['user_id' => $users[$i]->id, 'tiebreaker_total' => 41 + $i * 3]);
            // Ana al corriente, Beto debe 2 partidos, Carla nada depositado, Diego con saldo a favor.
            if ($amount = [15000, 5000, 0, 20000][$i]) {
                $member->deposits()->create(['amount_cents' => $amount, 'recorded_by' => $users[0]->id]);
            }
            foreach ($choices as $g => $home) {
                $member->picks()->create([
                    'game_id' => $games[$g]->id,
                    'team_id' => $home ? $games[$g]->home_team_id : $games[$g]->away_team_id,
                ]);
            }
        }
    }
}
