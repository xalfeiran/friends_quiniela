import { useQuery } from '@tanstack/react-query';
import { api } from '../api';
import { money } from '../money';
import type { PoolHome } from '../types';
import { BalanceText, Field, gamesCount, kickoff, Pending } from '../ui';
import { usePool } from './PoolLayout';

export function Home() {
  const { pool, user } = usePool();
  const home = useQuery({
    queryKey: ['pool', String(pool.id), 'home'],
    queryFn: () => api.get<PoolHome>(`/pools/${pool.id}/home`),
    refetchInterval: 60_000,
  });

  if (!home.data) return <Pending error={home.error} />;
  const { standings, recent_results } = home.data;
  const hasFee = pool.fee_type !== 'none';

  return (
    <div className="space-y-10">
      <section>
        <h2 className="mb-3">Tabla general</h2>
        <table className="w-full overflow-hidden rounded-md bg-white text-left">
          <thead className="text-sm text-muted">
            <tr>
              <th className="py-2 pl-3 font-semibold"><span className="sr-only">Lugar</span></th>
              <th className="px-2 py-2 font-semibold">Participante</th>
              {hasFee && <th className="px-2 py-2 text-right font-semibold">Depositado</th>}
              <th className="py-2 pr-3 pl-2 text-right font-semibold">Puntos</th>
            </tr>
          </thead>
          <tbody>
            {standings.map((row) => (
              <tr key={row.user_id} className="border-t border-line align-top">
                <td className="py-3 pl-3 text-xl leading-6 font-bold tabular-nums">{row.rank}</td>
                <td className="px-2 py-3 [overflow-wrap:anywhere]">
                  <span className={row.user_id === user.id ? 'bg-flag px-1 font-bold' : 'font-semibold'}>{row.name}{row.user_id === user.id && ' (tú)'}</span>
                  <span className="block text-sm text-muted"><span className="whitespace-nowrap">{gamesCount(row.games_played)},</span>{' '}
                    <span className="whitespace-nowrap">{row.correct === 1 ? '1 acierto' : `${row.correct} aciertos`}</span></span>
                </td>
                {hasFee && (
                  <td className="px-2 py-3 text-right tabular-nums">
                    {money(row.balance.deposited_cents)}
                    <span className="block text-sm"><BalanceText balance={row.balance} /></span>
                  </td>
                )}
                <td className="py-3 pr-3 pl-2 text-right text-xl leading-6 font-bold tabular-nums">{row.points}</td>
              </tr>
            ))}
          </tbody>
        </table>
        {pool.fee_type === 'per_game' && <p className="mt-2 text-sm text-muted">Cada partido en el que eliges cuesta {money(pool.fee_cents)}.</p>}
        {pool.fee_type === 'flat' && <p className="mt-2 text-sm text-muted">La cuota de la quiniela es de {money(pool.fee_cents)}.</p>}
        {standings.length === 0 && <p className="mt-3">Aún no hay participantes.</p>}
      </section>

      <section>
        <h2 className="mb-3">Últimos resultados</h2>
        {recent_results.length === 0 && <p>Aquí aparecerán los marcadores cuando termine el primer partido.</p>}
        <ul className="space-y-6">
          {recent_results.map((game) => (
            <li key={game.id}>
              <p className="mb-1 flex justify-between gap-2 text-sm text-muted">
                <span>{game.round_name}</span>
                <span>{kickoff(game.starts_at)}</span>
              </p>
              <Field game={game} />
              <p className="mt-2">
                {game.hits.length ? <>Acertaron: <strong>{game.hits.join(', ')}</strong></> : 'Nadie acertó este partido.'}
              </p>
            </li>
          ))}
        </ul>
      </section>
    </div>
  );
}
