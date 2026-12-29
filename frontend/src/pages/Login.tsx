import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { api } from '../api';
import type { User } from '../types';
import { ErrorText, Labeled } from '../ui';

export function Login() {
  const [form, setForm] = useState({ email: '', password: '', remember: true });
  const navigate = useNavigate();
  const next = (useLocation().state as { next?: string } | null)?.next ?? '/';
  const queryClient = useQueryClient();
  const login = useMutation({
    mutationFn: () => api.post<User>('/login', form),
    onSuccess: (user) => {
      queryClient.clear();
      queryClient.setQueryData(['me'], user);
      navigate(next, { replace: true });
    },
  });

  return (
    <main className="mx-auto max-w-sm px-4 py-12">
      <h1 className="mb-6">Entrar a la quiniela</h1>
      <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); login.mutate(); }}>
        <Labeled label="Correo">
          <input className="field" type="email" autoComplete="email" required value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
        </Labeled>
        <Labeled label="Contraseña">
          <input className="field" type="password" autoComplete="current-password" required value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} />
        </Labeled>
        <div className="flex flex-wrap items-center justify-between gap-x-4">
          <label className="flex min-h-11 items-center gap-2">
            <input className="size-5 accent-turf" type="checkbox" checked={form.remember} onChange={(e) => setForm({ ...form, remember: e.target.checked })} />
            Recordarme
          </label>
          <Link className="flex min-h-11 items-center underline underline-offset-4" to="/recuperar">Olvidé mi contraseña</Link>
        </div>
        <ErrorText error={login.error} />
        <button className="btn w-full" disabled={login.isPending}>Entrar</button>
      </form>
      <p className="mt-6 text-muted">¿Es tu primera vez? Abre el link de invitación que te mandaron para crear tu contraseña.</p>
    </main>
  );
}
