<?php

namespace App\Services;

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
                'round_id' => $round->id,
                'points' => $pool->pointsFor($round->kind),
            ]))
            ->whereNotNull('winner')
            ->keyBy('id');

        $rows = $pool->members()
            ->with(['user', 'picks' => fn ($q) => $q->whereIn('game_id', $games->keys())])
            ->withCount('picks as games_played')
            ->withSum('deposits', 'amount_cents')
            ->get()
            ->map(function (PoolMember $member) use ($pool, $games) {
                $hits = $member->picks->filter(
                    fn ($pick) => $games[$pick->game_id]['winner'] === $pick->team_id
                );

                return [
                    'user_id' => $member->user_id,
                    'name' => $member->user->name,
                    'points' => $hits->sum(fn ($pick) => $games[$pick->game_id]['points']),
                    'round_points' => $hits->groupBy(fn ($pick) => $games[$pick->game_id]['round_id'])
                        ->map(fn ($picks) => $picks->sum(fn ($pick) => $games[$pick->game_id]['points']))->all(),
                    'correct' => $hits->count(),
                    'games_played' => $member->games_played,
                    'balance' => Balance::for($pool, $member->games_played, (int) $member->deposits_sum_amount_cents),
                ];
            })
            ->all();

        usort($rows, fn ($a, $b) => [-$a['points'], $a['name']] <=> [-$b['points'], $b['name']]);

        // Los empates comparten lugar: 1, 1, 3.
        $rank = 0;
        foreach ($rows as $i => $row) {
            if ($i === 0 || $row['points'] !== $rows[$i - 1]['points']) {
                $rank = $i + 1;
            }
            $rows[$i] = ['rank' => $rank] + $row;
        }

        return $rows;
    }
}
