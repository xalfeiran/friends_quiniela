import { useQuery } from '@tanstack/react-query';
import { api } from '../api';
import { money } from '../money';
import type { PoolHome, Prizes, Winner } from '../types';
import { BalanceText, Field, gamesCount, kickoff, Pending } from '../ui';
import { usePool } from './PoolLayout';
import { RulesSummary } from './Rules';

export function Home() {
  const { pool, user } = usePool();
  const home = useQuery({
    queryKey: ['pool', String(pool.id), 'home'],
    queryFn: () => api.get<PoolHome>(`/pools/${pool.id}/home`),
    refetchInterval: 60_000,
  });

  if (!home.data) return <Pending error={home.error} />;
  const { standings, prizes, recent_results } = home.data;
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
        {standings.length === 0 && <p className="mt-3">Aún no hay participantes.</p>}
      </section>

      {prizes && standings.length > 0 && <PrizesSection prizes={prizes} />}

      <RulesSummary pool={pool} />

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

function PrizesSection({ prizes }: { prizes: Prizes }) {
  return (
    <section>
      <h2 className="mb-1">Premios</h2>
      <p className="mb-3">
        Bolsa: <strong>{money(prizes.pot_cents)}</strong>
        {prizes.unpaid_cents > 0 && <>. Faltan por pagar <strong className="text-miss">{money(prizes.unpaid_cents)}</strong></>}.
      </p>
      {!prizes.covers_rounds && <p className="mb-3 font-semibold text-miss">Con los participantes actuales, la bolsa no alcanza para los premios de cada ronda.</p>}
      <ul className="divide-y divide-line rounded-md bg-white">
        {prizes.rounds.map((round) => (
          <PrizeRow key={round.round_id} title={round.name} prize={round.prize_cents} complete={round.complete} winners={round.winners} />
        ))}
        <PrizeRow title="Final" prize={prizes.final.prize_cents} complete={prizes.final.complete} winners={prizes.final.winners} />
      </ul>
      {!prizes.final.complete && <p className="mt-2 text-sm text-muted">«Va ganando» se calcula con los resultados de hoy y puede cambiar.</p>}
    </section>
  );
}

function PrizeRow({ title, prize, complete, winners }: { title: string; prize: number; complete: boolean; winners: Winner[] }) {
  const one = winners.length === 1;
  return (
    <li className="px-3 py-3">
      <p className="flex justify-between gap-3"><span className="font-semibold">{title}</span><span className="font-bold tabular-nums">{money(prize)}</span></p>
      {winners.length === 0 ? (
        <p className="text-sm text-muted">{complete ? 'Nadie sumó puntos; se queda en la bolsa final.' : 'Todavía no hay puntos.'}</p>
      ) : (
        <>
          <p className={`text-sm ${complete ? 'font-bold text-turf' : 'text-muted'}`}>{complete ? (one ? 'Ganó' : 'Ganaron') : (one ? 'Va ganando' : 'Van ganando')}</p>
          <ul>
            {winners.map((w) => (
              <li key={w.user_id} className="flex justify-between gap-3"><span className="[overflow-wrap:anywhere]">{w.name}</span><span className="tabular-nums">{money(w.amount_cents)}</span></li>
            ))}
          </ul>
        </>
      )}
    </li>
  );
}
