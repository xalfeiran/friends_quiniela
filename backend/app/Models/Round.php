<?php

namespace App\Models;

use App\Enums\RoundKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['season_id', 'kind', 'name', 'position'])]
class Round extends Model
{
    public function games(): HasMany
    {
        return $this->hasMany(Game::class)->orderBy('starts_at')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['kind' => RoundKind::class];
    }
}
