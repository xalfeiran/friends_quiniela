import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { api } from '../api';
import { money, toCents } from '../money';
import type { Member, Pool } from '../types';
import { BalanceText, CopyLink, ErrorText, gamesCount, Pending } from '../ui';
import { usePool } from './PoolLayout';

export function Members() {
  const { pool } = usePool();
  const queryClient = useQueryClient();
  const [confirming, setConfirming] = useState<number | null>(null);
  const members = useQuery({ queryKey: ['pool', String(pool.id), 'members'], queryFn: () => api.get<Member[]>(`/pools/${pool.id}/members`) });

  const renew = useMutation({
    mutationFn: () => api.post<Pool>(`/pools/${pool.id}/invite`),
    onSuccess: (updated) => queryClient.setQueryData(['pool', String(pool.id)], updated),
  });
  const remove = useMutation({
    mutationFn: (id: number) => api.delete(`/pools/${pool.id}/members/${id}`),
    onSuccess: () => {
      setConfirming(null);
      return queryClient.invalidateQueries({ queryKey: ['pool', String(pool.id)] });
    },
  });

  return (
    <div className="space-y-10">
      <section className="space-y-3">
        <h2>Invitar participantes</h2>
        <p>Manda este link por WhatsApp o correo. Cada persona crea su contraseña al abrirlo.</p>
        {pool.invite_token && <CopyLink token={pool.invite_token} label="Link de invitación" />}
        <button className="btn-quiet" disabled={renew.isPending} onClick={() => renew.mutate()}>Cambiar el link</button>
        <p className="text-sm text-muted">Al cambiarlo, el anterior deja de funcionar. Quienes ya entraron no se ven afectados.</p>
        <ErrorText error={renew.error} />
      </section>

      <section>
        <h2 className="mb-3">Participantes</h2>
        <ErrorText error={remove.error} />
        {!members.data ? <Pending error={members.error} /> : (
          <ul className="divide-y divide-line rounded-md bg-white">
            {members.data.map((m) => (
              <li key={m.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                <div className="min-w-0 flex-1">
                  <p className="font-semibold">{m.name}{m.is_manager && ' (responsable)'}</p>
                  <p className="truncate text-sm text-muted">{m.email}</p>
                </div>
                <span className="text-sm text-muted">{gamesCount(m.games_played)}</span>
                {!m.is_manager && (confirming === m.id ? (
                  <span className="flex flex-wrap gap-2">
                    <button className="btn" disabled={remove.isPending} onClick={() => remove.mutate(m.id)}>Sacar y borrar sus predicciones</button>
                    <button className="btn-quiet" onClick={() => setConfirming(null)}>Cancelar</button>
                  </span>
                ) : (
                  <button className="min-h-11 underline underline-offset-4" onClick={() => setConfirming(m.id)}>Sacar</button>
                ))}
                {pool.fee_type !== 'none' && <Account pool={pool} member={m} />}
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}

function Account({ pool, member }: { pool: Pool; member: Member }) {
  const queryClient = useQueryClient();
  const [amount, setAmount] = useState('');
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['pool', String(pool.id)] });
  const add = useMutation({
    mutationFn: () => api.post(`/pools/${pool.id}/members/${member.id}/deposits`, { amount_cents: toCents(amount) }),
    onSuccess: () => { setAmount(''); return refresh(); },
  });
  const remove = useMutation({ mutationFn: (id: number) => api.delete(`/pools/${pool.id}/deposits/${id}`), onSuccess: refresh });

  return (
    <div className="basis-full space-y-2">
      <p>Depositado {money(member.balance.deposited_cents)}. <BalanceText balance={member.balance} /></p>
      <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); add.mutate(); }}>
        <input className="field min-w-0 flex-1 sm:max-w-40" type="number" inputMode="decimal" min="0.01" step="0.01" required placeholder="Monto" aria-label={`Monto del depósito de ${member.name}`} value={amount} onChange={(e) => setAmount(e.target.value)} />
        <button className="btn" disabled={add.isPending}>Registrar depósito</button>
      </form>
      <ErrorText error={add.error ?? remove.error} />
      {member.deposits.length > 0 && (
        <details>
          <summary className="flex min-h-11 cursor-pointer items-center underline underline-offset-4">Ver depósitos ({member.deposits.length})</summary>
          <ul>
            {member.deposits.map((d) => (
              <li key={d.id} className="flex items-center justify-between gap-3">
                <span>{money(d.amount_cents)}, {new Date(d.created_at).toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })}</span>
                <button className="min-h-11 underline underline-offset-4" disabled={remove.isPending} onClick={() => remove.mutate(d.id)}>Borrar depósito</button>
              </li>
            ))}
          </ul>
        </details>
      )}
    </div>
  );
}
