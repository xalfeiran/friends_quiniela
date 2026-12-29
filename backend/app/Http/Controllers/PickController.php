<?php

namespace App\Http\Controllers;

use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Models\Pick;
use App\Models\Pool;
use App\Models\PoolMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PickController extends Controller
{
    /** La boleta del usuario: rondas, juegos y lo que eligió en cada uno. */
    public function index(Request $request, Pool $pool): JsonResponse
    {
        $member = $this->member($request, $pool);
        $picks = $member->picks()->pluck('team_id', 'game_id');
        $rounds = $pool->rounds()->with(['games.awayTeam', 'games.homeTeam'])->get();

        return response()->json(['data' => [
            'rounds' => $rounds->map(fn ($round) => [
                'id' => $round->id,
                'name' => $round->name,
                'kind' => $round->kind,
                'points' => $pool->pointsFor($round->kind),
                'games' => $round->games->map(fn (Game $game) => [
                    ...(new GameResource($game))->resolve($request),
                    'my_team_id' => $picks[$game->id] ?? null,
                ]),
            ]),
            'tiebreaker' => [
                'total' => $member->tiebreaker_total,
                'locked' => (bool) $pool->superBowl()?->isLocked(),
            ],
        ]]);
    }

    public function update(Request $request, Pool $pool, Game $game): JsonResponse
    {
        $member = $this->member($request, $pool);
        $this->ensureGameInPool($pool, $game);

        $teamId = (int) $request->validate(['team_id' => ['required', 'integer']])['team_id'];

        if (! $game->hasTeam($teamId)) {
            throw ValidationException::withMessages(['team_id' => 'Ese equipo no juega este partido.']);
        }
        if ($game->isLocked()) {
            throw ValidationException::withMessages(['team_id' => 'El partido ya empezó y no se puede cambiar.']);
        }

        Pick::updateOrCreate(
            ['pool_member_id' => $member->id, 'game_id' => $game->id],
            ['team_id' => $teamId],
        );

        return response()->json(['data' => ['game_id' => $game->id, 'my_team_id' => $teamId]]);
    }

    public function tiebreaker(Request $request, Pool $pool): JsonResponse
    {
        $member = $this->member($request, $pool);
        $data = $request->validate(['total' => ['required', 'integer', 'between:0,200']]);

        if ($pool->superBowl()?->isLocked()) {
            throw ValidationException::withMessages(['total' => 'El Super Bowl ya empezó y no se puede cambiar.']);
        }
        $member->update(['tiebreaker_total' => $data['total']]);

        return response()->json(['data' => ['total' => $member->tiebreaker_total]]);
    }

    /** Qué eligió cada quien. Solo desde el kickoff, para que nadie copie. */
    public function forGame(Request $request, Pool $pool, Game $game): JsonResponse
    {
        $this->member($request, $pool);
        $this->ensureGameInPool($pool, $game);
        abort_unless($game->isLocked(), 403, 'Los picks se muestran cuando empieza el partido.');

        $picks = Pick::query()
            ->where('game_id', $game->id)
            ->whereRelation('member', 'pool_id', $pool->id)
            ->with('member.user')
            ->get()
            ->map(fn (Pick $pick) => ['name' => $pick->member->user->name, 'team_id' => $pick->team_id])
            ->sortBy('name')->values();

        return response()->json(['data' => $picks]);
    }

    private function member(Request $request, Pool $pool): PoolMember
    {
        Gate::authorize('participate', $pool);

        return $pool->members()->where('user_id', $request->user()->id)->firstOrFail();
    }

    private function ensureGameInPool(Pool $pool, Game $game): void
    {
        abort_unless($pool->rounds()->whereKey($game->round_id)->exists(), 404);
    }
}
