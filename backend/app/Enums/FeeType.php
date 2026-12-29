<?php

namespace App\Enums;

enum FeeType: string
{
    case None = 'none';
    case Flat = 'flat';        // una cuota por toda la quiniela
    case PerGame = 'per_game'; // se cobra cada partido en el que se eligió
}
