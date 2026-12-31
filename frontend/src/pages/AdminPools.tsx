import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { Link, Navigate, NavLink, Outlet } from 'react-router-dom';
import { api } from '../api';
import { useUser } from '../App';
import { money, toCents } from '../money';
import type { Pool, RoundKind } from '../types';
import { CopyLink, ErrorText, Labeled, Pending } from '../ui';
import { tabClass } from './PoolLayout';

export function AdminLayout() {
  if (!useUser().is_admin) return <Navigate to="/" replace />;
  return (
    <>
      <h1 className="pt-6">Administración</h1>
      <nav className="mt-2 mb-6 flex gap-6 border-b border-line">
        <NavLink end to="/admin" className={tabClass}>Quinielas</NavLink>
        <NavLink to="/admin/partidos" className={tabClass}>Partidos</NavLink>
      </nav>
      <Outlet />
    </>
  );
}

const ROUNDS: [RoundKind, string, number][] = [
  ['wild_card', 'Comodines', 1],
  ['divisional', 'Divisional', 2],
  ['conference', 'Conferencia', 5],
  ['super_bowl', 'Super Bowl', 10],
];
// $650 = 13 partidos de $50.
const DEFAULT_FEES = { flat: '650', per_game: '50', none: '' };
const DEFAULT_ROUND_PRIZE = '500';
const DEFAULTS = Object.fromEntries(ROUNDS.map(([kind, , points]) => [kind, points]));

export function AdminPools() {
  const queryClient = useQueryClient();
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['admin', 'pools'] });
  const pools = useQuery({ queryKey: ['admin', 'pools'], queryFn: () => api.get<Pool[]>('/admin/pools') });
  const [name, setName] = useState('');
  const [points, setPoints] = useState<Record<string, number>>(DEFAULTS);

  const [feeType, setFeeType] = useState<Pool['fee_type']>('flat');
  const [fee, setFee] = useState(DEFAULT_FEES.flat);
  const [roundPrize, setRoundPrize] = useState(DEFAULT_ROUND_PRIZE);
  const changeFeeType = (type: Pool['fee_type']) => { setFeeType(type); setFee(DEFAULT_FEES[type]); };

  const create = useMutation({
    mutationFn: () => api.post<Pool>('/admin/pools', {
      name,
      round_points: points,
      fee_type: feeType,
      ...(feeType === 'none' ? {} : { fee_cents: toCents(fee), round_prize_cents: toCents(roundPrize) }),
    }),
    onSuccess: () => { setName(''); changeFeeType('flat'); setRoundPrize(DEFAULT_ROUND_PRIZE); setPoints(DEFAULTS); return refresh(); },
  });
  const replace = useMutation({ mutationFn: (id: number) => api.post(`/admin/pools/${id}/manager-invite`), onSuccess: refresh });

  const remove = useMutation({ mutationFn: (id: number) => api.delete(`/admin/pools/${id}`), onSuccess: refresh });

  return (
    <div className="space-y-10">
      <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); create.mutate(); }}>
        <h2>Nueva quiniela</h2>
        <Labeled label="Nombre">
          <input className="field" required maxLength={60} value={name} onChange={(e) => setName(e.target.value)} />
        </Labeled>
        <fieldset>
          <legend className="mb-1 font-semibold">Puntos por acierto en cada ronda</legend>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {ROUNDS.map(([kind, label]) => (
              <label key={kind} className="text-sm">
                {label}
                <input className="field text-base" type="number" min={0} max={100} required value={points[kind]} onChange={(e) => setPoints({ ...points, [kind]: e.target.valueAsNumber })} />
              </label>
            ))}
          </div>
          <p className="mt-1 text-sm text-muted">Con 0, la ronda no cuenta. No se pueden cambiar después de crearla.</p>
        </fieldset>
        <div className="grid gap-4 sm:grid-cols-2">
          <Labeled label="Costo para participar">
            <select className="field" value={feeType} onChange={(e) => changeFeeType(e.target.value as Pool['fee_type'])}>
              <option value="flat">Cuota única</option>
              <option value="per_game">Por partido elegido</option>
              <option value="none">Sin costo</option>
            </select>
          </Labeled>
          {feeType !== 'none' && (
            <Labeled label={feeType === 'flat' ? 'Monto de la cuota' : 'Precio por partido'}>
              <input className="field" type="number" inputMode="decimal" min="0.01" step="0.01" required value={fee} onChange={(e) => setFee(e.target.value)} />
            </Labeled>
          )}
          {feeType !== 'none' && (
            <Labeled label="Premio de cada ronda" hint="Para quien gane cada ronda antes del Super Bowl. El resto de la bolsa se reparte 70/30 al final. Con 0, no hay premio por ronda.">
              <input className="field" type="number" inputMode="decimal" min="0" step="0.01" required value={roundPrize} onChange={(e) => setRoundPrize(e.target.value)} />
            </Labeled>
          )}
        </div>
        <ErrorText error={create.error} />
        <button className="btn" disabled={create.isPending}>Crear quiniela</button>
      </form>

      <section>
        <h2 className="mb-3">Quinielas creadas</h2>
        <ErrorText error={replace.error ?? remove.error} />
        {!pools.data ? <Pending error={pools.error} /> : pools.data.length === 0 ? <p>Crea la primera con el formulario de arriba.</p> : (
          <ul className="divide-y divide-line rounded-md bg-white">
            {pools.data.map((pool) => (
              <li key={pool.id} className="space-y-3 px-4 py-4">
                <div className="flex justify-between gap-3">
                  <Link to={`/quiniela/${pool.id}`} className="-my-2 flex min-h-11 items-center font-bold underline underline-offset-4">{pool.name}</Link>
                  <span className="whitespace-nowrap text-muted">{pool.members_count} participantes</span>
                </div>
                <p>Responsable: <strong>{pool.manager_name ?? 'pendiente de aceptar'}</strong></p>
                <p>{pool.fee_type === 'none' ? 'Sin costo' : `${money(pool.fee_cents)} ${pool.fee_type === 'flat' ? 'de cuota única' : 'por partido'}`}</p>
                {pool.manager_token ? (
                  <>
                    <p className="text-sm text-muted">Manda este link a la persona responsable. Sirve una sola vez.</p>
                    <CopyLink token={pool.manager_token} label={`Link de responsable de ${pool.name}`} />
                  </>
                ) : (
                  <button className="min-h-11 text-left underline underline-offset-4" disabled={replace.isPending} onClick={() => replace.mutate(pool.id)}>Crear link para cambiar de responsable</button>
                )}
                <button className="block min-h-11 underline underline-offset-4" disabled={remove.isPending} onClick={() => confirm(`¿Borrar la quiniela ${pool.name}?`) && remove.mutate(pool.id)}>Borrar quiniela</button>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
