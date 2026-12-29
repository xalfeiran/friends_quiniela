<?php

namespace App\Models;

use App\Enums\GameStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['round_id', 'away_team_id', 'home_team_id', 'starts_at', 'status', 'away_score', 'home_score', 'external_id', 'auto_sync'])]
class Game extends Model
{
    protected $attributes = ['status' => 'scheduled', 'auto_sync' => true];

    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function picks(): HasMany
    {
        return $this->hasMany(Pick::class);
    }

    /** Única regla de cierre: a partir del kickoff nadie elige y todos ven. */
    public function isLocked(): bool
    {
        return $this->status !== GameStatus::Scheduled || $this->starts_at->lte(now());
    }

    /** Null si no ha terminado o si empató (posible en temporada regular). */
    public function winnerTeamId(): ?int
    {
        if ($this->status !== GameStatus::Final || $this->away_score === $this->home_score) {
            return null;
        }

        return $this->away_score > $this->home_score ? $this->away_team_id : $this->home_team_id;
    }

    public function hasTeam(int $teamId): bool
    {
        return in_array($teamId, [$this->away_team_id, $this->home_team_id], true);
    }

    protected function casts(): array
    {
        return [
            'status' => GameStatus::class,
            'starts_at' => 'datetime',
            'auto_sync' => 'boolean',
            'away_score' => 'integer',
            'home_score' => 'integer',
            'away_team_id' => 'integer',
            'home_team_id' => 'integer',
        ];
    }
}
