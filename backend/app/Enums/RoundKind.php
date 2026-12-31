<?php

namespace App\Enums;

enum RoundKind: string
{
    case Regular = 'regular';
    case WildCard = 'wild_card';
    case Divisional = 'divisional';
    case Conference = 'conference';
    case SuperBowl = 'super_bowl';

    /** Puntos por acierto si quien crea la quiniela no los cambia. 0 = la ronda no cuenta. */
    public function defaultPoints(): int
    {
        return match ($this) {
            self::Regular => 0,
            self::WildCard => 1,
            self::Divisional => 2,
            self::Conference => 5,
            self::SuperBowl => 10,
        };
    }

    /** Partidos de la ronda en el formato actual de la NFL. */
    public function expectedGames(): int
    {
        return match ($this) {
            self::Regular, self::SuperBowl => 1,
            self::WildCard => 6,
            self::Divisional => 4,
            self::Conference => 2,
        };
    }

    /** @return array<string, int> */
    public static function defaultPointsMap(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(fn (self $kind) => $kind->defaultPoints(), self::cases()),
        );
    }
}
