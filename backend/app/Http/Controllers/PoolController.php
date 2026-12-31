<?php

namespace App\Http\Controllers;

use App\Http\Resources\GameResource;
use App\Http\Resources\PoolResource;
use App\Models\Pool;
use App\Models\PoolMember;
use App\Services\Balance;
use App\Services\Prizes;
use App\Services\RecentResults;
use App\Services\Standings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PoolController extends Controller
{
    /** Quinielas en las que participa el usuario. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return PoolResource::collection(
            $request->user()->pools()->with('manager')->withCount('members')->latest('pools.id')->get()
        );
    }

    public function show(Request $request, Pool $pool): PoolResource
    {
        Gate::authorize('view', $pool);

        return $this->detail($request, $pool);
    }

    /** Pantalla de inicio: tabla general, premios y últimos resultados. */
    public function home(Request $request, Pool $pool, Standings $standings, Prizes $prizes, RecentResults $results): JsonResponse
    {
        Gate::authorize('view', $pool);
        $rows = $standings->for($pool);

        return response()->json(['data' => [
            'standings' => $rows,
            'prizes' => $prizes->for($pool, $rows),
            'recent_results' => $results->for($pool)->map(fn (array $row) => [
                ...(new GameResource($row['game']))->resolve($request),
                'round_name' => $row['game']->round->name,
                'hits' => $row['hits'],
            ]),
        ]]);
    }

    public function members(Pool $pool): JsonResponse
    {
        Gate::authorize('manage', $pool);

        return response()->json([
            'data' => $pool->members()->with(['user', 'deposits' => fn ($q) => $q->latest('id')])->withCount('picks')->get()
                ->map(fn (PoolMember $member) => [
                    'id' => $member->id,
                    'name' => $member->user->name,
                    'email' => $member->user->email,
                    'is_manager' => $member->user_id === $pool->manager_id,
                    'games_played' => $member->picks_count,
                    'balance' => Balance::for($pool, $member->picks_count, (int) $member->deposits->sum('amount_cents')),
                    'deposits' => $member->deposits->map(fn ($deposit) => [
                        'id' => $deposit->id,
                        'amount_cents' => $deposit->amount_cents,
                        'created_at' => $deposit->created_at->toIso8601ZuluString(),
                    ]),
                ])
                ->sortBy('name')->values(),
        ]);
    }

    public function removeMember(Pool $pool, PoolMember $member): JsonResponse
    {
        Gate::authorize('manage', $pool);
        abort_unless($member->pool_id === $pool->id, 404);

        if ($member->user_id === $pool->manager_id) {
            throw ValidationException::withMessages(['member' => 'El responsable no se puede sacar de su quiniela.']);
        }
        if ($member->deposits()->exists()) {
            throw ValidationException::withMessages(['member' => 'Tiene depósitos registrados. Bórralos antes de sacarlo.']);
        }
        $member->delete();

        return response()->json(status: 204);
    }

    /** Cambia el link: el anterior deja de servir. */
    public function renewInvite(Request $request, Pool $pool): PoolResource
    {
        Gate::authorize('manage', $pool);
        $pool->update(['invite_token' => Pool::newToken()]);

        return $this->detail($request, $pool);
    }

    private function detail(Request $request, Pool $pool): PoolResource
    {
        return new PoolResource($pool->load('manager')->loadCount('members')->loadExists([
            'members as is_member' => fn ($q) => $q->where('user_id', $request->user()->id),
        ]));
    }
}
