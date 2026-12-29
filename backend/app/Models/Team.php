<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['abbreviation', 'name', 'conference'])]
class Team extends Model
{
    public $timestamps = false;
}
