<?php

namespace Database\Seeders;

use App\Enums\RoundKind;
use App\Models\Season;
use App\Models\Team;
use Illuminate\Database\Seeder;

/** Datos fijos: equipos y rondas de playoffs. Se puede ejecutar varias veces. */
class DatabaseSeeder extends Seeder
{
    private const TEAMS = [
        'AFC' => [
            'BAL' => 'Baltimore Ravens', 'BUF' => 'Buffalo Bills', 'CIN' => 'Cincinnati Bengals', 'CLE' => 'Cleveland Browns',
            'DEN' => 'Denver Broncos', 'HOU' => 'Houston Texans', 'IND' => 'Indianapolis Colts', 'JAX' => 'Jacksonville Jaguars',
            'KC' => 'Kansas City Chiefs', 'LV' => 'Las Vegas Raiders', 'LAC' => 'Los Angeles Chargers', 'MIA' => 'Miami Dolphins',
            'NE' => 'New England Patriots', 'NYJ' => 'New York Jets', 'PIT' => 'Pittsburgh Steelers', 'TEN' => 'Tennessee Titans',
        ],
        'NFC' => [
            'ARI' => 'Arizona Cardinals', 'ATL' => 'Atlanta Falcons', 'CAR' => 'Carolina Panthers', 'CHI' => 'Chicago Bears',
            'DAL' => 'Dallas Cowboys', 'DET' => 'Detroit Lions', 'GB' => 'Green Bay Packers', 'LAR' => 'Los Angeles Rams',
            'MIN' => 'Minnesota Vikings', 'NO' => 'New Orleans Saints', 'NYG' => 'New York Giants', 'PHI' => 'Philadelphia Eagles',
            'SF' => 'San Francisco 49ers', 'SEA' => 'Seattle Seahawks', 'TB' => 'Tampa Bay Buccaneers', 'WAS' => 'Washington Commanders',
        ],
    ];

    public function run(): void
    {
        foreach (self::TEAMS as $conference => $teams) {
            foreach ($teams as $abbreviation => $name) {
                Team::updateOrCreate(['abbreviation' => $abbreviation], compact('name', 'conference'));
            }
        }

        $season = Season::firstOrCreate(['year' => 2026]);
        // Las posiciones 1-18 quedan libres para las semanas de temporada regular.
        foreach ([
            [19, RoundKind::WildCard, 'Comodines'],
            [20, RoundKind::Divisional, 'Divisional'],
            [21, RoundKind::Conference, 'Finales de conferencia'],
            [22, RoundKind::SuperBowl, 'Super Bowl'],
        ] as [$position, $kind, $name]) {
            $season->rounds()->updateOrCreate(['position' => $position], compact('kind', 'name'));
        }
    }
}
