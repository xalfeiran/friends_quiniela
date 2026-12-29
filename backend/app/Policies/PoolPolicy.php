<?php

namespace App\Policies;

use App\Models\Pool;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Quien no tiene acceso recibe 404 y no 403: no debe saber que la quiniela existe. */
class PoolPolicy
{
    public function view(User $user, Pool $pool): Response
    {
        return $this->allowIf($user->is_admin || $this->isMember($user, $pool));
    }

    /** Predecir: el administrador no puede si no es participante. */
    public function participate(User $user, Pool $pool): Response
    {
        return $this->allowIf($this->isMember($user, $pool));
    }

    /** Invitar y sacar participantes. */
    public function manage(User $user, Pool $pool): Response
    {
        return $this->allowIf($user->is_admin || $pool->manager_id === $user->id);
    }

    private function isMember(User $user, Pool $pool): bool
    {
        return $pool->members()->where('user_id', $user->id)->exists();
    }

    private function allowIf(bool $allowed): Response
    {
        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
