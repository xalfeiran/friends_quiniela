<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['year'])]
class Season extends Model
{
    public function rounds(): HasMany
    {
        return $this->hasMany(Round::class)->orderBy('position');
    }

    public static function current(): self
    {
        return self::query()->latest('year')->firstOrFail();
    }
}
