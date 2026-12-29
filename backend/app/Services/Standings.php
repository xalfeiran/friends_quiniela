<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Models\Pool;
use App\Models\PoolMember;
use App\Models\Round;

/**
 * Calcula la tabla a partir de picks y marcadores en cada lectura.
 *
 * No se guardan puntos: así, corregir un marcador corrige la tabla sin recalcular nada.
 */
class Standings
{
    /**
     * @return list<array<string, mixed>>
     */
    public function for(Pool $pool): array
    {
        $games = $pool->rounds()->with('games')->get()
            ->flatMap(fn (Round $round) => $round->games->map(fn ($game) => [
                'id' => $game->id,
                'winner' => $game->winnerTeamId(),
                'points' => $pool->pointsFor($round->kind),
            ]))
            ->whereNotNull('winner')
            ->keyBy('id');

        $superBowl = $pool->superBowl();
        $superBowlTotal = $superBowl?->status === GameStatus::Final
            ? $superBowl->away_score + $superBowl->home_score
            : null;

        $rows = $pool->members()
            ->with(['user', 'picks' => fn ($q) => $q->whereIn('game_id', $games->keys())])
            ->withCount('picks as games_played')
            ->withSum('deposits', 'amount_cents')
            ->get()
            ->map(function (PoolMember $member) use ($pool, $games, $superBowl, $superBowlTotal) {
                $hits = $member->picks->filter(
                    fn ($pick) => $games[$pick->game_id]['winner'] === $pick->team_id
                );
                $guess = $member->tiebreaker_total;

                return [
                    'user_id' => $member->user_id,
                    'name' => $member->user->name,
                    'points' => $hits->sum(fn ($pick) => $games[$pick->game_id]['points']),
                    'correct' => $hits->count(),
                    'games_played' => $member->games_played,
                    'balance' => Balance::for($pool, $member->games_played, (int) $member->deposits_sum_amount_cents),
                    // Igual que los picks: secreto hasta el kickoff.
                    'tiebreaker_total' => $superBowl?->isLocked() ? $guess : null,
                    'tiebreaker_diff' => $superBowlTotal !== null && $guess !== null
                        ? abs($superBowlTotal - $guess)
                        : null,
                ];
            })
            ->all();

        // Quien no dio desempate queda detrás de quien sí, a igualdad de puntos.
        $key = fn (array $row) => [-$row['points'], $row['tiebreaker_diff'] ?? PHP_INT_MAX];

        usort($rows, fn ($a, $b) => [$key($a), $a['name']] <=> [$key($b), $b['name']]);

        // Los empates completos comparten lugar: 1, 1, 3.
        $rank = 0;
        foreach ($rows as $i => $row) {
            if ($i === 0 || $key($row) !== $key($rows[$i - 1])) {
                $rank = $i + 1;
            }
            $rows[$i] = ['rank' => $rank] + $row;
        }

        return $rows;
    }
}
