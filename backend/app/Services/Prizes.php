<?php

namespace App\Services;

use App\Enums\FeeType;
use App\Enums\GameStatus;
use App\Enums\RoundKind;
use App\Models\Pool;
use App\Models\Round;
use Illuminate\Support\Collection;

/**
 * Reparte la bolsa: un premio por ronda antes del Super Bowl y el resto 70/30 entre primero y segundo.
 *
 * La bolsa son las cuotas que se deben, estén pagadas o no. La app solo calcula; no paga a nadie.
 */
class Prizes
{
    private const FIRST_PLACE_PERCENT = 70;

    /**
     * @param  list<array<string, mixed>>  $standings  Lo que devuelve Standings::for().
     * @return ?array<string, mixed> Null si la quiniela no tiene costo.
     */
    public function for(Pool $pool, array $standings): ?array
    {
        if ($pool->fee_type === FeeType::None) {
            return null;
        }

        $rows = collect($standings);
        $rounds = $pool->rounds()->with('games')->get();
        $complete = $rounds->mapWithKeys(fn (Round $round) => [$round->id => $this->isComplete($round)]);

        $roundPrizes = $rounds
            ->filter(fn (Round $round) => $pool->round_prize_cents > 0 && $round->kind !== RoundKind::SuperBowl)
            ->map(function (Round $round) use ($pool, $rows, $complete) {
                $best = $rows->max(fn (array $row) => $row['round_points'][$round->id] ?? 0);

                return [
                    'round_id' => $round->id,
                    'name' => $round->name,
                    'prize_cents' => $pool->round_prize_cents,
                    'complete' => $complete[$round->id],
                    // Con cero puntos nadie gana la ronda.
                    'winners' => $best > 0
                        ? $this->split($pool->round_prize_cents, $rows->filter(fn (array $row) => ($row['round_points'][$round->id] ?? 0) === $best))
                        : [],
                ];
            })->values();

        $pot = $rows->sum('balance.owed_cents');
        // Si una ronda terminó sin ganador, su premio se queda en la bolsa final.
        $reserved = $roundPrizes->reject(fn (array $r) => $r['complete'] && $r['winners'] === [])->sum('prize_cents');
        $final = max(0, $pot - $reserved);

        return [
            'pot_cents' => $pot,
            'unpaid_cents' => $rows->sum('balance.debt_cents'),
            'covers_rounds' => $pot >= $reserved,
            'rounds' => $roundPrizes->all(),
            'final' => [
                'prize_cents' => $final,
                'complete' => $complete->every(fn (bool $done) => $done),
                'winners' => $this->finalWinners($final, $rows),
            ],
        ];
    }

    /** @return list<array{name: string, amount_cents: int}> */
    private function finalWinners(int $prize, Collection $rows): array
    {
        if ($rows->max('points') <= 0) {
            return [];
        }

        $first = $rows->where('rank', 1);
        $second = $rows->where('rank', 2);
        // Empate en primero: se reparten todo y no hay segundo lugar (los lugares son 1, 1, 3).
        if ($second->isEmpty()) {
            return $this->split($prize, $first);
        }
        $firstPrize = intdiv($prize * self::FIRST_PLACE_PERCENT, 100);

        return [...$this->split($firstPrize, $first), ...$this->split($prize - $firstPrize, $second)];
    }

    /** Partes iguales; los centavos que sobran van a los primeros para que la suma cuadre. */
    private function split(int $cents, Collection $rows): array
    {
        $base = intdiv($cents, $rows->count());
        $extra = $cents % $rows->count();

        return $rows->values()->map(fn (array $row, int $i) => [
            'user_id' => $row['user_id'],
            'name' => $row['name'],
            'rank' => $row['rank'],
            'amount_cents' => $base + ($i < $extra ? 1 : 0),
        ])->all();
    }

    /** Con menos partidos de los esperados todavía faltan cruces por cargar. */
    private function isComplete(Round $round): bool
    {
        return $round->games->count() >= $round->kind->expectedGames()
            && $round->games->every(fn ($game) => $game->status === GameStatus::Final);
    }
}
