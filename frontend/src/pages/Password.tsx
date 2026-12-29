import { useMutation } from '@tanstack/react-query';
import { useState } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { api } from '../api';
import { ErrorText, Labeled } from '../ui';

export function ForgotPassword() {
  const [email, setEmail] = useState('');
  const send = useMutation({ mutationFn: () => api.post('/forgot-password', { email }) });

  return (
    <main className="mx-auto max-w-sm px-4 py-12">
      <h1 className="mb-6">Recuperar contraseña</h1>
      {send.isSuccess ? (
        <p role="status">Si <strong className="break-words">{email}</strong> tiene una cuenta, le llegará un correo con un link para crear otra contraseña. Revisa también el correo no deseado.</p>
      ) : (
        <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); send.mutate(); }}>
          <Labeled label="Correo de tu cuenta">
            <input className="field" type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
          </Labeled>
          <ErrorText error={send.error} />
          <button className="btn w-full" disabled={send.isPending}>Enviar link</button>
        </form>
      )}
      <Link className="mt-4 inline-flex min-h-11 items-center underline underline-offset-4" to="/entrar">Volver a entrar</Link>
    </main>
  );
}

export function ResetPassword() {
  const { token } = useParams();
  const [params] = useSearchParams();
  const [password, setPassword] = useState('');
  const email = params.get('email') ?? '';
  const reset = useMutation({ mutationFn: () => api.post('/reset-password', { token, email, password }) });

  return (
    <main className="mx-auto max-w-sm px-4 py-12">
      <h1 className="mb-6">Crear contraseña nueva</h1>
      {reset.isSuccess ? (
        <>
          <p role="status" className="mb-4">Tu contraseña quedó cambiada.</p>
          <Link className="btn w-full" to="/entrar">Entrar</Link>
        </>
      ) : (
        <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); reset.mutate(); }}>
          <input type="hidden" autoComplete="username" value={email} readOnly />
          <Labeled label="Contraseña nueva" hint="Mínimo 8 caracteres.">
            <input className="field" type="password" autoComplete="new-password" required minLength={8} value={password} onChange={(e) => setPassword(e.target.value)} />
          </Labeled>
          <ErrorText error={reset.error} />
          <button className="btn w-full" disabled={reset.isPending}>Guardar contraseña</button>
          {reset.error && <Link className="inline-flex min-h-11 items-center underline underline-offset-4" to="/recuperar">Pedir otro link</Link>}
        </form>
      )}
    </main>
  );
}
