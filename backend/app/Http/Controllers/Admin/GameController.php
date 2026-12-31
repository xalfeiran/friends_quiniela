<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GameStatus;
use App\Enums\RoundKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Models\Round;
use App\Models\Season;
use App\Models\Team;
use App\Services\SyncGames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class GameController extends Controller
{
    /** Todo lo que necesita la pantalla de administración en una sola llamada. */
    public function index(Request $request): JsonResponse
    {
        $rounds = Season::current()->rounds()->with(['games.awayTeam', 'games.homeTeam'])->get();

        return response()->json(['data' => [
            'last_sync' => Cache::get(SyncGames::LAST_SYNC_KEY),
            'teams' => Team::query()->orderBy('name')->get(),
            'rounds' => $rounds->map(fn (Round $round) => [
                'id' => $round->id,
                'name' => $round->name,
                'kind' => $round->kind,
                'games' => GameResource::collection($round->games)->resolve($request),
            ]),
        ]]);
    }

    public function store(Request $request): GameResource
    {
        $data = $request->validate([
            'round_id' => ['required', 'integer', 'exists:rounds,id'],
            'away_team_id' => ['required', 'integer', 'exists:teams,id'],
            'home_team_id' => ['required', 'integer', 'exists:teams,id', 'different:away_team_id'],
            'starts_at' => ['required', 'date'],
        ]);

        $round = Round::findOrFail($data['round_id']);
        if ($round->kind === RoundKind::SuperBowl && $round->games()->exists()) {
            throw ValidationException::withMessages(['round_id' => 'El Super Bowl de esta temporada ya está cargado.']);
        }
        $data['starts_at'] = Carbon::parse($data['starts_at'])->utc();

        return new GameResource(Game::create($data)->load('awayTeam', 'homeTeam'));
    }

    /** Horario, marcador y equipos. Los equipos ya no cambian cuando alguien eligió. */
    public function update(Request $request, Game $game): GameResource
    {
        $data = $request->validate([
            'away_team_id' => ['required_with:home_team_id', 'integer', 'exists:teams,id'],
            'home_team_id' => ['required_with:away_team_id', 'integer', 'exists:teams,id', 'different:away_team_id'],
            'starts_at' => ['sometimes', 'date'],
            'status' => ['sometimes', Rule::enum(GameStatus::class)],
            'away_score' => ['sometimes', 'nullable', 'integer', 'between:0,200'],
            'home_score' => ['sometimes', 'nullable', 'integer', 'between:0,200'],
            'auto_sync' => ['sometimes', 'boolean'],
        ]);
        // Lo capturado a mano no lo pisa la actualización automática, salvo que se pida.
        $data += ['auto_sync' => false];
        if (isset($data['starts_at'])) {
            $data['starts_at'] = Carbon::parse($data['starts_at'])->utc();
        }

        $wasLocked = $game->isLocked();
        $game->fill($data);
        // Una vez cerrado no se reabre: las predicciones de los demás ya fueron visibles.
        if ($wasLocked && ! $game->isLocked()) {
            throw ValidationException::withMessages(['status' => 'El partido ya se cerró y no se puede reabrir.']);
        }
        if ($game->isDirty(['away_team_id', 'home_team_id']) && $game->picks()->exists()) {
            throw ValidationException::withMessages(['away_team_id' => 'Ya hay predicciones en este partido; no se pueden cambiar los equipos.']);
        }
        if ($game->status !== GameStatus::Scheduled && ! $game->hasTeams()) {
            throw ValidationException::withMessages(['status' => 'Primero define los dos equipos.']);
        }
        if ($game->status === GameStatus::Final) {
            if ($game->away_score === null || $game->home_score === null) {
                throw ValidationException::withMessages(['status' => 'Para finalizar hacen falta los dos marcadores.']);
            }
            if ($game->away_score === $game->home_score && $game->round->kind !== RoundKind::Regular) {
                throw ValidationException::withMessages(['status' => 'En playoffs no hay empates: revisa el marcador.']);
            }
        }
        $game->save();

        return new GameResource($game->load('awayTeam', 'homeTeam'));
    }

    /** Botón "Actualizar ahora". */
    public function sync(SyncGames $sync): JsonResponse
    {
        try {
            $changed = $sync->run();
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['sync' => 'No se pudieron traer los marcadores. Captúralos a mano o inténtalo más tarde.']);
        }

        return response()->json(['data' => ['changed' => $changed]]);
    }

    public function destroy(Game $game): JsonResponse
    {
        if ($game->picks()->exists()) {
            throw ValidationException::withMessages(['game' => 'Ya hay picks en este partido; no se puede borrar.']);
        }
        $game->delete();

        return response()->json(status: 204);
    }
}
