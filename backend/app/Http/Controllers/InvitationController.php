<?php

namespace App\Http\Controllers;

use App\Http\Resources\PoolResource;
use App\Models\Pool;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/**
 * Única puerta de entrada al sistema: no existe registro abierto.
 *
 * El token decide el papel: manager_token (un solo uso) nombra al responsable
 * e invite_token (reutilizable) agrega participantes.
 */
class InvitationController extends Controller
{
    public function show(string $token): JsonResponse
    {
        $pool = $this->find($token);

        return response()->json(['data' => [
            'pool_name' => $pool->name,
            'role' => $pool->manager_token === $token ? 'manager' : 'participant',
            'manager_name' => $pool->manager?->name,
        ]]);
    }

    /** Persona nueva: define su contraseña y entra con la sesión iniciada. */
    public function register(Request $request, string $token): PoolResource
    {
        $this->find($token);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', Password::min(8)],
        ]);

        [$user, $pool] = DB::transaction(function () use ($data, $token) {
            $user = User::create($data);

            return [$user, $this->join($token, $user)];
        });

        Auth::guard('web')->login($user, remember: true);
        $request->session()->regenerate();
        $request->setUserResolver(fn () => $user);

        return new PoolResource($pool);
    }

    /** Persona que ya tiene cuenta y sesión. */
    public function accept(Request $request, string $token): PoolResource
    {
        return new PoolResource(DB::transaction(fn () => $this->join($token, $request->user())));
    }

    private function join(string $token, User $user): Pool
    {
        // Con candado: dos personas no pueden gastar a la vez el mismo link de responsable.
        $pool = $this->find($token, lock: true);

        if ($pool->manager_token === $token) {
            $pool->update(['manager_id' => $user->id, 'manager_token' => null]);
        }
        $pool->members()->createOrFirst(['user_id' => $user->id]);

        return $pool->load('manager')->loadCount('members');
    }

    private function find(string $token, bool $lock = false): Pool
    {
        $pool = Pool::query()
            ->where(fn ($q) => $q->where('invite_token', $token)->orWhere('manager_token', $token))
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->first();
        abort_unless($pool !== null, 404, 'Este link ya no es válido. Pide uno nuevo a quien te invitó.');

        return $pool;
    }
}
