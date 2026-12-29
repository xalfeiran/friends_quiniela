<?php

namespace App\Http\Controllers;

use App\Enums\FeeType;
use App\Models\Deposit;
use App\Models\Pool;
use App\Models\PoolMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DepositController extends Controller
{
    public function store(Request $request, Pool $pool, PoolMember $member): JsonResponse
    {
        Gate::authorize('manage', $pool);
        abort_unless($member->pool_id === $pool->id, 404);
        if ($pool->fee_type === FeeType::None) {
            throw ValidationException::withMessages(['amount_cents' => 'Esta quiniela no tiene costo.']);
        }

        $data = $request->validate(['amount_cents' => ['required', 'integer', 'between:1,100000000']]);
        $deposit = $member->deposits()->create($data + ['recorded_by' => $request->user()->id]);

        return response()->json(['data' => ['id' => $deposit->id]], 201);
    }

    /** Para corregir un depósito mal capturado. */
    public function destroy(Pool $pool, Deposit $deposit): JsonResponse
    {
        Gate::authorize('manage', $pool);
        abort_unless($deposit->member->pool_id === $pool->id, 404);
        $deposit->delete();

        return response()->json(status: 204);
    }
}
