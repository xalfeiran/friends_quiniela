<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Enums\RoundKind;
use App\Models\Game;
use App\Models\Round;
use App\Models\Season;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Crea partidos y actualiza marcadores desde el proveedor. */
class SyncGames
{
    public const LAST_SYNC_KEY = 'scores.last_sync';

    public function __construct(private EspnScoreboard $scoreboard) {}

    /**
     * @param  bool  $liveOnly  Solo rondas con partidos que ya empezaron y no han terminado.
     * @return int Partidos creados o modificados.
     */
    public function run(bool $liveOnly = false): int
    {
        $season = Season::current();
        $rounds = $season->rounds()
            ->when($liveOnly, fn ($q) => $q->whereHas('games', fn ($q) => $q
                ->where('auto_sync', true)
                ->where('status', '!=', GameStatus::Final)
                ->whereBetween('starts_at', [now()->subDay(), now()])))
            ->get();
        if ($rounds->isEmpty()) {
            return 0;
        }

        // Si la tarea programada y el botón coinciden, el segundo espera su turno.
        return Cache::lock('scores.sync', 120)->block(30, function () use ($season, $rounds) {
            $teams = Team::query()->pluck('id', 'abbreviation');
            $changed = 0;
            foreach ($rounds as $round) {
                foreach ($this->scoreboard->gamesFor($season, $round) as $data) {
                    $changed += (int) $this->apply($round, $data, $teams[$data['away']] ?? null, $teams[$data['home']] ?? null);
                }
            }
            Cache::forever(self::LAST_SYNC_KEY, now()->toIso8601ZuluString());

            return $changed;
        });
    }

    private function apply(Round $round, array $data, ?int $awayId, ?int $homeId): bool
    {
        if ($awayId === null || $homeId === null) {
            Log::warning('Marcadores: equipo desconocido', ['away' => $data['away'], 'home' => $data['home']]);

            return false;
        }

        // Si el administrador ya lo había creado a mano, se adopta en vez de duplicarlo.
        $game = Game::query()->where('external_id', $data['external_id'])->first()
            ?? $round->games()->whereNull('external_id')
                ->where('away_team_id', $awayId)->where('home_team_id', $homeId)->first()
            ?? $this->nearestWithoutTeams($round, $data['starts_at'])
            ?? new Game(['round_id' => $round->id, 'away_team_id' => $awayId, 'home_team_id' => $homeId]);

        if (! $game->auto_sync) {
            return false;
        }
        if ($game->away_team_id !== $awayId || $game->home_team_id !== $homeId) {
            if ($game->picks()->exists()) {
                Log::warning('Marcadores: cambiaron los equipos de un partido con predicciones', ['game' => $game->id]);

                return false;
            }
            $game->fill(['away_team_id' => $awayId, 'home_team_id' => $homeId]);
        }

        $game->external_id = $data['external_id'];
        // Una vez cerrado no se reabre: las predicciones de los demás ya fueron visibles.
        $wasLocked = $game->exists && $game->isLocked();
        $previousStart = $game->starts_at;
        $game->starts_at = $data['starts_at'];
        if ($wasLocked && ! $game->isLocked()) {
            $game->starts_at = $previousStart;
        }

        $goesBack = $data['status'] === GameStatus::Scheduled
            || ($game->status === GameStatus::Final && $data['status'] !== GameStatus::Final);
        $impossibleTie = $data['status'] === GameStatus::Final
            && $data['away_score'] === $data['home_score'] && $round->kind !== RoundKind::Regular;
        if ($impossibleTie) {
            Log::warning('Marcadores: final empatado en playoffs', ['game' => $game->id]);
        } elseif (! $goesBack) {
            $game->fill(['status' => $data['status'], 'away_score' => $data['away_score'], 'home_score' => $data['home_score']]);
        }

        $dirty = $game->isDirty();
        $game->save();

        return $dirty;
    }

    /** El partido "por definir" de la ronda con el horario más parecido, para llenarlo en vez de duplicarlo. */
    private function nearestWithoutTeams(Round $round, Carbon $startsAt): ?Game
    {
        return $round->games()->whereNull('external_id')->whereNull('away_team_id')->whereNull('home_team_id')->get()
            ->sortBy(fn (Game $game) => abs($game->starts_at->getTimestamp() - $startsAt->getTimestamp()))
            ->first();
    }
}
