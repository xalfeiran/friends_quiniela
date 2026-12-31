import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, Navigate, Outlet, Route, Routes, useNavigate, useOutletContext } from 'react-router-dom';
import { api, ApiError } from './api';
import { AdminGamesPage } from './pages/AdminGames';
import { AdminLayout, AdminPools } from './pages/AdminPools';
import { Home } from './pages/Home';
import { InvitationPage } from './pages/Invitation';
import { Login } from './pages/Login';
import { Members } from './pages/Members';
import { ForgotPassword, ResetPassword } from './pages/Password';
import { Picks } from './pages/Picks';
import { PoolLayout } from './pages/PoolLayout';
import { Rules } from './pages/Rules';
import type { Pool, User } from './types';
import { Pending } from './ui';

export const useMe = () =>
  useQuery({
    queryKey: ['me'],
    queryFn: () =>
      api.get<User>('/me').catch((e) => {
        if (e instanceof ApiError && e.status === 401) return null;
        throw e;
      }),
    staleTime: Infinity,
  });

export const useUser = () => useOutletContext<User>();

export function App() {
  return (
    <Routes>
      <Route path="/entrar" element={<Login />} />
      <Route path="/recuperar" element={<ForgotPassword />} />
      <Route path="/restablecer/:token" element={<ResetPassword />} />
      <Route path="/invitacion/:token" element={<InvitationPage />} />
      <Route element={<Shell />}>
        <Route index element={<Start />} />
        <Route path="/quiniela/:poolId" element={<PoolLayout />}>
          <Route index element={<Home />} />
          <Route path="predicciones" element={<Picks />} />
          <Route path="reglas" element={<Rules />} />
          <Route path="participantes" element={<Members />} />
        </Route>
        <Route path="/admin" element={<AdminLayout />}>
          <Route index element={<AdminPools />} />
          <Route path="partidos" element={<AdminGamesPage />} />
        </Route>
        <Route path="*" element={<Navigate to="/" replace />} />
      </Route>
    </Routes>
  );
}

function Shell() {
  const me = useMe();
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const logout = useMutation({
    mutationFn: () => api.post('/logout'),
    onSuccess: () => {
      queryClient.clear();
      navigate('/entrar');
    },
  });

  if (me.data === undefined) return <main className="mx-auto max-w-3xl px-4"><Pending error={me.error} /></main>;
  if (me.data === null) return <Navigate to="/entrar" replace />;

  return (
    <>
      <header className="bg-ink text-white">
        <div className="mx-auto flex min-h-14 max-w-3xl items-center gap-4 px-4">
          <Link to="/" className="flex min-h-11 items-center text-xl font-bold" style={{ fontStretch: '80%' }}>Quiniela</Link>
          {me.data.is_admin && <Link to="/admin" className="flex min-h-11 items-center underline underline-offset-4">Administración</Link>}
          <button className="ml-auto min-h-11 underline underline-offset-4" onClick={() => logout.mutate()}>Salir</button>
        </div>
      </header>
      <main className="mx-auto max-w-3xl px-4 pb-16">
        <Outlet context={me.data} />
      </main>
    </>
  );
}

/** Con una sola quiniela se entra directo a su inicio. */
function Start() {
  const user = useUser();
  const pools = useQuery({ queryKey: ['pools'], queryFn: () => api.get<Pool[]>('/pools') });

  if (!pools.data) return <Pending error={pools.error} />;
  if (pools.data.length === 0 && user.is_admin) return <Navigate to="/admin" replace />;
  if (pools.data.length === 1) return <Navigate to={`/quiniela/${pools.data[0].id}`} replace />;

  return (
    <section className="space-y-4 py-6">
      <h1>Tus quinielas</h1>
      {pools.data.length === 0 && <p>Todavía no participas en ninguna. Pide el link de invitación a la persona responsable y ábrelo aquí.</p>}
      <ul className="space-y-2">
        {pools.data.map((pool) => (
          <li key={pool.id}>
            <Link to={`/quiniela/${pool.id}`} className="flex min-h-14 items-center justify-between rounded-md bg-white px-4 hover:bg-flag/40">
              <span className="font-semibold">{pool.name}</span>
              <span className="text-muted">{pool.members_count} participantes</span>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}
