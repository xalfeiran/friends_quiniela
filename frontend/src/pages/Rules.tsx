import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { money } from '../money';
import type { Pool, RoundKind } from '../types';
import { usePool } from './PoolLayout';

const ROUNDS: [RoundKind, string, number][] = [
  ['wild_card', 'Comodines', 6],
  ['divisional', 'Divisional', 4],
  ['conference', 'Finales de conferencia', 2],
  ['super_bowl', 'Super Bowl', 1],
];

const roundsOf = (pool: Pool) => ROUNDS.filter(([kind]) => pool.round_points[kind] > 0);
const hasRoundPrize = (pool: Pool) => pool.round_prize_cents > 0 && roundsOf(pool).some(([kind]) => kind !== 'super_bowl');

/** Lo esencial, para el inicio de la quiniela. */
export function RulesSummary({ pool }: { pool: Pool }) {
  const items: [string, string][] = [
    ['Cierre', 'a las 12 de la noche del día anterior a cada partido, hora del centro de México.'],
    ['Puntos por acierto', `${roundsOf(pool).map(([kind, name]) => `${name} ${pool.round_points[kind]}`).join(', ')}.`],
  ];
  if (pool.fee_type === 'none') items.push(['Cuota', 'sin costo.']);
  if (pool.fee_type === 'flat') items.push(['Cuota', `${money(pool.fee_cents)} por toda la quiniela.`]);
  if (pool.fee_type === 'per_game') items.push(['Cuota', `${money(pool.fee_cents)} por cada partido en el que eliges.`]);
  if (pool.fee_type !== 'none') {
    items.push(['Premios', hasRoundPrize(pool)
      ? `${money(pool.round_prize_cents)} por ronda antes del Super Bowl; el resto, 70% al primer lugar y 30% al segundo.`
      : '70% de la bolsa al primer lugar y 30% al segundo.']);
    items.push(['Empates', 'el premio se reparte en partes iguales.']);
  }

  return (
    <section>
      <h2 className="mb-3">Reglas</h2>
      <ul className="space-y-2 rounded-md bg-white px-3 py-3">
        {items.map(([title, text]) => <li key={title}><strong>{title}:</strong> {text}</li>)}
      </ul>
      <Link to="reglas" className="inline-flex min-h-11 items-center underline underline-offset-4">Ver el reglamento completo</Link>
    </section>
  );
}

/** El reglamento sale de la configuración de la quiniela: no se puede desfasar de lo que calcula la app. */
export function Rules() {
  const { pool } = usePool();
  const rounds = roundsOf(pool);

  return (
    <div className="space-y-8">
      <Section title="Hasta cuándo puedes elegir">
        <p>Cada partido cierra a las <strong>12 de la noche del día anterior</strong>, hora del centro de México. Por ejemplo, los partidos del domingo se pueden elegir hasta que termina el sábado.</p>
        <p>Al cerrar, ya nadie puede cambiar su predicción y todos ven lo que eligieron los demás.</p>
      </Section>

      <Section title="Puntos">
        <table className="w-full rounded-md bg-white text-left">
          <thead className="text-sm text-muted">
            <tr>
              <th className="px-3 py-2 font-semibold">Ronda</th>
              <th className="px-3 py-2 text-right font-semibold">Partidos</th>
              <th className="px-3 py-2 text-right font-semibold">Puntos por acierto</th>
            </tr>
          </thead>
          <tbody>
            {rounds.map(([kind, name, games]) => (
              <tr key={kind} className="border-t border-line">
                <td className="px-3 py-2 font-semibold">{name}</td>
                <td className="px-3 py-2 text-right tabular-nums">{games}</td>
                <td className="px-3 py-2 text-right font-bold tabular-nums">{pool.round_points[kind]}</td>
              </tr>
            ))}
          </tbody>
        </table>
        <p>Si no eliges un partido, no sumas puntos en él.</p>
      </Section>

      <Section title="Cuota">
        {pool.fee_type === 'none' && <p>Esta quiniela no tiene costo ni premios en dinero.</p>}
        {pool.fee_type === 'flat' && <p>Cada participante aporta <strong>{money(pool.fee_cents)}</strong> por toda la quiniela, aunque entre tarde o deje partidos sin elegir. De preferencia, en un solo pago.</p>}
        {pool.fee_type === 'per_game' && <p>Cada partido en el que eliges cuesta <strong>{money(pool.fee_cents)}</strong>.</p>}
      </Section>

      {pool.fee_type !== 'none' && (
        <Section title="Premios">
          <ul className="list-disc space-y-2 pl-5">
            {hasRoundPrize(pool) && <li><strong>{money(pool.round_prize_cents)} en cada ronda antes del Super Bowl</strong> para quien sume más puntos en esa ronda. Si hay empate, se reparten en partes iguales. Si nadie acierta, el premio se queda en la bolsa final.</li>}
            <li><strong>{hasRoundPrize(pool) ? 'El resto de la bolsa' : 'La bolsa'}, al terminar el torneo:</strong> 70% para el primer lugar y 30% para el segundo.</li>
            <li><strong>Empate en primer lugar:</strong> se reparten el 100% en partes iguales y no hay premio de segundo lugar.</li>
            <li><strong>Empate en segundo lugar:</strong> se reparten el 30% en partes iguales.</li>
          </ul>
        </Section>
      )}
    </div>
  );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return <section className="space-y-3"><h2>{title}</h2>{children}</section>;
}
