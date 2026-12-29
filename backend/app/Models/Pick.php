<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['pool_member_id', 'game_id', 'team_id'])]
class Pick extends Model
{
    public function member(): BelongsTo
    {
        return $this->belongsTo(PoolMember::class, 'pool_member_id');
    }

    protected function casts(): array
    {
        return ['team_id' => 'integer', 'game_id' => 'integer', 'pool_member_id' => 'integer'];
    }
}
