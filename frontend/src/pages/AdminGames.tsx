import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { api } from '../api';
import type { AdminGames, Game, Team } from '../types';
import { ErrorText, kickoff, Labeled, Pending } from '../ui';

const EMPTY = { round_id: '', away_team_id: '', home_team_id: '', starts_at: '' };

export function AdminGamesPage() {
  const queryClient = useQueryClient();
  // Un marcador cambia tablas y resultados de todas las quinielas.
  const refresh = () => queryClient.invalidateQueries({ predicate: (q) => q.queryKey[0] !== 'me' });
  const data = useQuery({ queryKey: ['admin', 'games'], queryFn: () => api.get<AdminGames>('/admin/games') });
  const [form, setForm] = useState(EMPTY);
  const create = useMutation({
    mutationFn: () => api.post('/admin/games', { ...form, starts_at: new Date(form.starts_at).toISOString() }),
    onSuccess: () => { setForm({ ...EMPTY, round_id: form.round_id }); return refresh(); },
  });

  const sync = useMutation({ mutationFn: () => api.post<{ changed: number }>('/admin/games/sync'), onSuccess: refresh });

  if (!data.data) return <Pending error={data.error} />;
  const { teams, rounds, last_sync } = data.data;

  const select = (key: 'round_id' | 'away_team_id' | 'home_team_id', label: string, options: { id: number; name: string }[]) => (
    <Labeled label={label}>
      <select className="field" required value={form[key]} onChange={(e) => setForm({ ...form, [key]: e.target.value })}>
        <option value="" disabled>Elegir</option>
        {options.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
      </select>
    </Labeled>
  );

  return (
    <div className="space-y-10">
      <section className="space-y-3">
        <h2>Marcadores automáticos</h2>
        <p>Los partidos aparecen solos cuando se confirman equipos y horario, y el marcador se actualiza durante el juego.</p>
        <p className="text-muted">{last_sync ? `Última actualización: ${kickoff(last_sync)}` : 'Todavía no se ha actualizado.'}</p>
        <button className="btn" disabled={sync.isPending} onClick={() => sync.mutate()}>{sync.isPending ? 'Actualizando…' : 'Actualizar ahora'}</button>
        {sync.data && <p role="status">{sync.data.changed === 0 ? 'No había cambios.' : `Partidos actualizados: ${sync.data.changed}.`}</p>}
        <ErrorText error={sync.error} />
      </section>

      <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); create.mutate(); }}>
        <h2>Agregar partido a mano</h2>
        <div className="grid gap-4 sm:grid-cols-2">
          {select('round_id', 'Ronda', rounds)}
          <Labeled label="Fecha y hora" hint="En la hora de este dispositivo.">
            <input className="field" type="datetime-local" required value={form.starts_at} onChange={(e) => setForm({ ...form, starts_at: e.target.value })} />
          </Labeled>
          {select('away_team_id', 'Visitante', teams)}
          {select('home_team_id', 'Local', teams)}
        </div>
        <ErrorText error={create.error} />
        <button className="btn" disabled={create.isPending}>Agregar partido</button>
      </form>

      {rounds.filter((r) => r.games.length > 0).map((round) => (
        <section key={round.id}>
          <h2 className="mb-3">{round.name}</h2>
          <ul className="divide-y divide-line rounded-md bg-white">
            {round.games.map((game) => (game.away_team && game.home_team
              ? <GameRow key={[game.id, game.status, game.away_score, game.home_score].join()} game={game} away={game.away_team} home={game.home_team} onSaved={refresh} />
              : <UndefinedRow key={[game.id, game.starts_at].join()} game={game} teams={teams} onSaved={refresh} />))}
          </ul>
        </section>
      ))}
    </div>
  );
}

function GameRow({ game, away, home, onSaved }: { game: Game; away: Team; home: Team; onSaved: () => Promise<void> }) {
  const [form, setForm] = useState({ away: game.away_score?.toString() ?? '', home: game.home_score?.toString() ?? '', status: game.status });
  const score = (value: string) => (value === '' ? null : Number(value));
  const save = useMutation({
    mutationFn: () => api.patch(`/admin/games/${game.id}`, { away_score: score(form.away), home_score: score(form.home), status: form.status }),
    onSuccess: onSaved,
  });
  const automate = useMutation({ mutationFn: () => api.patch(`/admin/games/${game.id}`, { auto_sync: true }), onSuccess: onSaved });
  const remove = useMutation({ mutationFn: () => api.delete(`/admin/games/${game.id}`), onSuccess: onSaved });

  const input = (key: 'away' | 'home', abbreviation: string) => (
    <label className="flex items-center gap-2 font-bold">
      {abbreviation}
      <input className="field w-20 font-normal" type="number" min={0} max={200} value={form[key]} onChange={(e) => setForm({ ...form, [key]: e.target.value })} />
    </label>
  );

  return (
    <li className="space-y-2 px-4 py-4">
      <p className="text-sm text-muted">{kickoff(game.starts_at)}</p>
      <form className="flex flex-wrap items-center gap-3" onSubmit={(e) => { e.preventDefault(); save.mutate(); }}>
        {input('away', away.abbreviation)}
        {input('home', home.abbreviation)}
        <select className="field w-auto" aria-label="Estado" value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value as Game['status'] })}>
          <option value="scheduled">Programado</option>
          <option value="live">En juego</option>
          <option value="final">Final</option>
        </select>
        <button className="btn" disabled={save.isPending}>Guardar marcador</button>
        {game.status === 'scheduled' && <button type="button" className="min-h-11 underline underline-offset-4" onClick={() => remove.mutate()}>Borrar</button>}
      </form>
      {!game.auto_sync && (
        <p className="flex flex-wrap items-center gap-x-3">
          Capturado a mano; no se actualiza solo.
          <button className="min-h-11 underline underline-offset-4" disabled={automate.isPending} onClick={() => automate.mutate()}>Volver a automático</button>
        </p>
      )}
      <ErrorText error={save.error ?? remove.error ?? automate.error} />
    </li>
  );
}

/** Valor para <input type="datetime-local">, en la hora de este dispositivo. */
const localInput = (iso: string) => {
  const date = new Date(iso);
  return new Date(date.getTime() - date.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
};

/** Partido con fecha y sin equipos: al guardarlos se abre a predicciones y sigue en automático. */
function UndefinedRow({ game, teams, onSaved }: { game: Game; teams: Team[]; onSaved: () => Promise<void> }) {
  const [form, setForm] = useState({ away: '', home: '', starts_at: localInput(game.starts_at) });
  const save = useMutation({
    mutationFn: () => api.patch(`/admin/games/${game.id}`, {
      away_team_id: Number(form.away), home_team_id: Number(form.home), starts_at: new Date(form.starts_at).toISOString(), auto_sync: true,
    }),
    onSuccess: onSaved,
  });
  const select = (key: 'away' | 'home', label: string) => (
    <Labeled label={label}>
      <select className="field" required value={form[key]} onChange={(e) => setForm({ ...form, [key]: e.target.value })}>
        <option value="" disabled>Por definir</option>
        {teams.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
      </select>
    </Labeled>
  );

  return (
    <li className="space-y-3 px-4 py-4">
      <p className="text-sm text-muted">{kickoff(game.starts_at)}, equipos por definir</p>
      <form className="grid gap-3 sm:grid-cols-3" onSubmit={(e) => { e.preventDefault(); save.mutate(); }}>
        {select('away', 'Visitante')}
        {select('home', 'Local')}
        <Labeled label="Fecha y hora">
          <input className="field" type="datetime-local" required value={form.starts_at} onChange={(e) => setForm({ ...form, starts_at: e.target.value })} />
        </Labeled>
        <button className="btn sm:justify-self-start" disabled={save.isPending}>Guardar equipos</button>
      </form>
      <ErrorText error={save.error} />
    </li>
  );
}
