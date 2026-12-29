<?php

namespace App\Models;

use App\Enums\FeeType;
use App\Enums\RoundKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['season_id', 'manager_id', 'name', 'invite_token', 'manager_token', 'round_points', 'fee_type', 'fee_cents'])]
class Pool extends Model
{
    protected $attributes = ['fee_type' => 'none', 'fee_cents' => 0];

    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(PoolMember::class);
    }

    public function pointsFor(RoundKind $kind): int
    {
        return (int) ($this->round_points[$kind->value] ?? 0);
    }

    /** Rondas que cuentan en esta quiniela. */
    public function rounds(): Builder
    {
        return Round::query()
            ->where('season_id', $this->season_id)
            ->whereIn('kind', array_keys(array_filter($this->round_points)))
            ->orderBy('position');
    }

    public function superBowl(): ?Game
    {
        return Game::query()
            ->whereHas('round', fn (Builder $q) => $q
                ->where('season_id', $this->season_id)
                ->where('kind', RoundKind::SuperBowl))
            ->first();
    }

    public static function newToken(): string
    {
        return Str::random(40);
    }

    protected function casts(): array
    {
        return ['round_points' => 'array', 'manager_id' => 'integer', 'fee_type' => FeeType::class, 'fee_cents' => 'integer'];
    }
}
