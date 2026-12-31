import { useQuery } from '@tanstack/react-query';
import { NavLink, Outlet, useOutletContext, useParams } from 'react-router-dom';
import { api } from '../api';
import { useUser } from '../App';
import type { Pool, User } from '../types';
import { Pending } from '../ui';

export const usePool = () => useOutletContext<{ pool: Pool; user: User }>();

export const tabClass = ({ isActive }: { isActive: boolean }) =>
  `flex min-h-11 items-center border-b-4 font-semibold ${isActive ? 'border-ink' : 'border-transparent text-muted'}`;

export function PoolLayout() {
  const { poolId } = useParams();
  const user = useUser();
  const pool = useQuery({ queryKey: ['pool', poolId], queryFn: () => api.get<Pool>(`/pools/${poolId}`) });

  if (!pool.data) return <Pending error={pool.error} />;

  return (
    <>
      <h1 className="pt-6">{pool.data.name}</h1>
      <nav className="mt-2 mb-6 flex flex-wrap gap-x-6 border-b border-line">
        <NavLink end to={`/quiniela/${poolId}`} className={tabClass}>Inicio</NavLink>
        {pool.data.is_member && <NavLink to="predicciones" className={tabClass}>Predicciones</NavLink>}
        <NavLink to="reglas" className={tabClass}>Reglas</NavLink>
        {pool.data.can_manage && <NavLink to="participantes" className={tabClass}>Participantes</NavLink>}
      </nav>
      <Outlet context={{ pool: pool.data, user }} />
    </>
  );
}
