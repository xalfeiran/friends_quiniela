import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { api } from '../api';
import { useMe } from '../App';
import type { Invitation, Pool } from '../types';
import { ErrorText, Labeled, Pending } from '../ui';

export function InvitationPage() {
  const { token } = useParams();
  const path = `/invitations/${token}`;
  const me = useMe();
  const invitation = useQuery({ queryKey: ['invitation', token], queryFn: () => api.get<Invitation>(path), staleTime: Infinity });
  const [form, setForm] = useState({ name: '', email: '', password: '' });
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  const join = useMutation({
    mutationFn: () => (me.data ? api.post<Pool>(`${path}/accept`) : api.post<Pool>(`${path}/register`, { ...form, email: form.email.trim().toLowerCase() })),
    onSuccess: async (pool) => {
      await queryClient.invalidateQueries({ queryKey: ['me'] });
      queryClient.removeQueries({ queryKey: ['pools'] });
      navigate(`/quiniela/${pool.id}`, { replace: true });
    },
  });

  if (!invitation.data || me.data === undefined) {
    return <main className="mx-auto max-w-sm px-4"><Pending error={invitation.error ?? me.error} /></main>;
  }
  const { pool_name, role, manager_name } = invitation.data;

  return (
    <main className="mx-auto max-w-sm px-4 py-12">
      <h1>{pool_name}</h1>
      <p className="mt-2 mb-6">
        {role === 'manager'
          ? 'Vas a ser responsable de esta quiniela: tú invitas a los participantes y también puedes jugar.'
          : `${manager_name ?? 'El administrador'} te invitó a participar.`}
      </p>
      <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); join.mutate(); }}>
        {me.data ? (
          <p>Entrarás como <strong>{me.data.name}</strong>.</p>
        ) : (
          <>
            <Labeled label="Nombre" hint="Así te verán en la tabla.">
              <input className="field" autoComplete="name" required maxLength={40} value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
            </Labeled>
            <Labeled label="Correo">
              <input className="field" type="email" autoComplete="email" required value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
            </Labeled>
            <Labeled label="Crea tu contraseña" hint="Mínimo 8 caracteres.">
              <input className="field" type="password" autoComplete="new-password" required minLength={8} value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} />
            </Labeled>
          </>
        )}
        <ErrorText error={join.error} />
        <button className="btn w-full" disabled={join.isPending}>Unirme a la quiniela</button>
      </form>
      {!me.data && (
        <p className="mt-6">
          ¿Ya tienes cuenta? <Link className="font-semibold underline" to="/entrar" state={{ next: `/invitacion/${token}` }}>Entra con ella</Link>
        </p>
      )}
    </main>
  );
}
