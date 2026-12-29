<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\Pool;
use Illuminate\Support\Collection;

/** Últimos partidos terminados de una quiniela y quiénes acertaron cada uno. */
class RecentResults
{
    /** @return Collection<int, array{game: Game, hits: list<string>}> */
    public function for(Pool $pool, int $limit = 5): Collection
    {
        return Game::query()
            ->whereIn('round_id', $pool->rounds()->pluck('id'))
            ->where('status', GameStatus::Final)
            ->with([
                'round', 'awayTeam', 'homeTeam',
                'picks' => fn ($q) => $q->whereRelation('member', 'pool_id', $pool->id)->with('member.user'),
            ])
            ->latest('starts_at')->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (Game $game) => [
                'game' => $game,
                'hits' => $game->picks
                    ->where('team_id', $game->winnerTeamId())
                    ->map(fn ($pick) => $pick->member->user->name)
                    ->sort()->values()->all(),
            ]);
    }
}
