<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Registro de un pago hecho fuera de la app; aquí no se mueve dinero. */
#[Fillable(['pool_member_id', 'recorded_by', 'amount_cents'])]
class Deposit extends Model
{
    public function member(): BelongsTo
    {
        return $this->belongsTo(PoolMember::class, 'pool_member_id');
    }

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'pool_member_id' => 'integer'];
    }
}
