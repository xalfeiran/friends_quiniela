<?php

namespace Database\Seeders;

use App\Models\Season;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Los 13 partidos de playoffs de la temporada 2026, con fecha y hora pero con equipos por definir.
 *
 * Se puede ejecutar varias veces: solo agrega los que falten en cada ronda.
 * Uso: php artisan db:seed --class=PlayoffScheduleSeeder --force
 */
class PlayoffScheduleSeeder extends Seeder
{
    /** Hora del este de EE. UU. Fuente: Wikipedia, "2026–27 NFL playoffs" (30 dic 2026); la NFL puede moverlas. */
    private const KICKOFFS = [
        'wild_card' => [
            '2027-01-16 13:05', '2027-01-16 16:35',
            '2027-01-17 13:00', '2027-01-17 16:40', '2027-01-17 20:15',
            '2027-01-18 20:15',
        ],
        'divisional' => ['2027-01-23 16:35', '2027-01-23 20:15', '2027-01-24 15:05', '2027-01-24 18:40'],
        'conference' => ['2027-01-31 15:05', '2027-01-31 18:40'],
        'super_bowl' => ['2027-02-14 18:30'],
    ];

    public function run(): void
    {
        $rounds = Season::query()->where('year', 2026)->firstOrFail()->rounds()->with('games')->get();

        foreach ($rounds as $round) {
            $kickoffs = collect(self::KICKOFFS[$round->kind->value] ?? [])
                ->map(fn (string $time) => Carbon::parse($time, 'America/New_York')->utc());
            $missing = max(0, $kickoffs->count() - $round->games->count());

            $kickoffs
                ->reject(fn (Carbon $time) => $round->games->contains(fn ($game) => $game->starts_at->equalTo($time)))
                ->take($missing)
                ->each(fn (Carbon $time) => $round->games()->create(['starts_at' => $time]));
        }
    }
}
