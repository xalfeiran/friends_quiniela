<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FeeType;
use App\Enums\RoundKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\PoolResource;
use App\Models\Pool;
use App\Models\Season;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PoolController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return PoolResource::collection(
            Pool::query()->with('manager')->withCount('members')->latest('id')->get()
        );
    }

    /** Nace sin responsable: se le manda el link con manager_token. */
    public function store(Request $request): PoolResource
    {
        $kinds = array_column(RoundKind::cases(), 'value');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'round_points' => ['sometimes', 'array:'.implode(',', $kinds)],
            'round_points.*' => ['required', 'integer', 'between:0,100'],
            'fee_type' => ['sometimes', Rule::enum(FeeType::class)],
            'fee_cents' => ['required_if:fee_type,flat,per_game', 'integer', 'between:1,100000000'],
            'round_prize_cents' => ['sometimes', 'integer', 'between:0,100000000'],
        ]);

        $points = array_map(intval(...), $data['round_points'] ?? []) + RoundKind::defaultPointsMap();
        if (array_sum($points) === 0) {
            throw ValidationException::withMessages(['round_points' => 'Al menos una ronda debe dar puntos.']);
        }

        $feeType = FeeType::from($data['fee_type'] ?? 'none');
        $pool = Pool::create([
            'season_id' => Season::current()->id,
            'name' => $data['name'],
            'invite_token' => Pool::newToken(),
            'manager_token' => Pool::newToken(),
            'round_points' => $points,
            'fee_type' => $feeType,
            'fee_cents' => $feeType === FeeType::None ? 0 : $data['fee_cents'],
            'round_prize_cents' => $feeType === FeeType::None ? 0 : ($data['round_prize_cents'] ?? 0),
        ]);

        return new PoolResource($pool->loadCount('members'));
    }

    /** Para deshacer una quiniela mal creada; con actividad ya no se puede. */
    public function destroy(Pool $pool): JsonResponse
    {
        if ($pool->members()->where(fn ($q) => $q->has('picks')->orHas('deposits'))->exists()) {
            throw ValidationException::withMessages(['pool' => 'Ya tiene predicciones o depósitos; no se puede borrar.']);
        }
        $pool->delete();

        return response()->json(status: 204);
    }

    /** Nuevo link de responsable. El actual sigue en su puesto hasta que alguien lo acepte. */
    public function renewManagerInvite(Pool $pool): PoolResource
    {
        $pool->update(['manager_token' => Pool::newToken()]);

        return new PoolResource($pool->load('manager')->loadCount('members'));
    }
}
