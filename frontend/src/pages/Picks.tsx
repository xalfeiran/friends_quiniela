import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { api } from '../api';
import type { Slip, SlipGame } from '../types';
import { ErrorText, Field, kickoff, Labeled, Pending } from '../ui';
import { usePool } from './PoolLayout';

export function Picks() {
  const { pool } = usePool();
  const queryClient = useQueryClient();
  const key = ['pool', String(pool.id), 'slip'];
  const slip = useQuery({ queryKey: key, queryFn: () => api.get<Slip>(`/pools/${pool.id}/games`), refetchInterval: 60_000 });

  // Se guarda al tocar: pinta al instante y vuelve a lo guardado si el servidor lo rechaza.
  const pick = useMutation({
    mutationFn: ({ game, teamId }: { game: SlipGame; teamId: number }) => api.put(`/pools/${pool.id}/games/${game.id}/pick`, { team_id: teamId }),
    onMutate: async ({ game, teamId }) => {
      await queryClient.cancelQueries({ queryKey: key });
      queryClient.setQueryData<Slip>(key, (old) => old && {
        ...old,
        rounds: old.rounds.map((r) => ({ ...r, games: r.games.map((g) => (g.id === game.id ? { ...g, my_team_id: teamId } : g)) })),
      });
    },
    onSettled: () => queryClient.invalidateQueries({ queryKey: key }),
  });

  if (!slip.data) return <Pending error={slip.error} />;
  const missing = slip.data.rounds.flatMap((r) => r.games).filter((g) => !g.locked && !g.my_team_id).length;

  return (
    <div className="space-y-10">
      <div>
        <p>Toca al equipo que crees que gana. Se guarda solo y lo puedes cambiar hasta que empiece el partido.</p>
        {missing > 0 && <p className="mt-2 font-bold">{missing === 1 ? 'Te falta 1 partido por elegir.' : `Te faltan ${missing} partidos por elegir.`}</p>}
        <ErrorText error={pick.error} />
      </div>

      {slip.data.rounds.map((round) => (
        <section key={round.id}>
          <div className="mb-3 flex items-baseline justify-between gap-2">
            <h2>{round.name}</h2>
            <span className="text-muted">{round.points === 1 ? '1 punto' : `${round.points} puntos`} por acierto</span>
          </div>
          {round.games.length === 0 && <p className="text-muted">Los partidos aparecerán cuando se definan los equipos.</p>}
          <ul className="space-y-6">
            {round.games.map((game) => (
              <li key={game.id}>
                <p className="mb-1 flex justify-between gap-2 text-sm text-muted">
                  <span>{kickoff(game.starts_at)}</span>
                  <Status game={game} />
                </p>
                <Field game={game} picked={game.my_team_id} onPick={game.locked ? undefined : (teamId) => pick.mutate({ game, teamId })} />
                {game.locked && <Others poolId={pool.id} game={game} />}
              </li>
            ))}
          </ul>
        </section>
      ))}

      <Tiebreaker poolId={pool.id} value={slip.data.tiebreaker} onSaved={() => queryClient.invalidateQueries({ queryKey: key })} />
    </div>
  );
}

function Status({ game }: { game: SlipGame }) {
  if (!game.locked) return <span>{game.my_team_id ? 'Elegido' : 'Sin elegir'}</span>;
  if (game.status !== 'final') return <span className="font-semibold text-ink">En juego</span>;
  if (!game.my_team_id) return <span>No elegiste</span>;
  return game.my_team_id === game.winner_team_id
    ? <span className="font-bold text-turf">Acertaste</span>
    : <span className="font-bold text-miss">Fallaste</span>;
}

function Others({ poolId, game }: { poolId: number; game: SlipGame }) {
  const [open, setOpen] = useState(false);
  const picks = useQuery({
    queryKey: ['pool', String(poolId), 'picks', game.id],
    queryFn: () => api.get<{ name: string; team_id: number }[]>(`/pools/${poolId}/games/${game.id}/picks`),
    enabled: open,
  });
  const names = (teamId: number) => picks.data?.filter((p) => p.team_id === teamId).map((p) => p.name).join(', ') || 'nadie';

  return (
    <details className="mt-1" onToggle={(e) => setOpen(e.currentTarget.open)}>
      <summary className="flex min-h-11 cursor-pointer items-center underline underline-offset-4">Ver qué eligieron los demás</summary>
      {picks.data ? (
        <p>
          <strong>{game.away_team.abbreviation}:</strong> {names(game.away_team.id)}<br />
          <strong>{game.home_team.abbreviation}:</strong> {names(game.home_team.id)}
        </p>
      ) : <Pending error={picks.error} />}
    </details>
  );
}

function Tiebreaker({ poolId, value, onSaved }: { poolId: number; value: Slip['tiebreaker']; onSaved: () => void }) {
  const [total, setTotal] = useState(value.total?.toString() ?? '');
  const save = useMutation({
    mutationFn: () => api.put(`/pools/${poolId}/tiebreaker`, { total: Number(total) }),
    onSuccess: onSaved,
  });
  const saved = value.total !== null && total === String(value.total);

  return (
    <section>
      <h2 className="mb-2">Desempate</h2>
      <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); save.mutate(); }}>
        <Labeled label="¿Cuántos puntos sumarán los dos equipos en el Super Bowl?" hint="Si hay empate en la tabla, gana quien más se acerque.">
          <input className="field max-w-32" type="number" inputMode="numeric" min={0} max={200} required disabled={value.locked} value={total} onChange={(e) => setTotal(e.target.value)} />
        </Labeled>
        <ErrorText error={save.error} />
        {!value.locked && <button className="btn" disabled={save.isPending || saved}>{saved ? 'Desempate guardado' : 'Guardar desempate'}</button>}
      </form>
    </section>
  );
}
