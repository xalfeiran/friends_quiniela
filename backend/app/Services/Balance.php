<?php

namespace App\Services;

use App\Enums\FeeType;
use App\Models\Pool;

/** Cuentas de un participante. Todo en centavos enteros para no arrastrar decimales. */
class Balance
{
    /** @return array{owed_cents: int, deposited_cents: int, debt_cents: int, credit_cents: int, debt_games: ?int} */
    public static function for(Pool $pool, int $gamesPlayed, int $depositedCents): array
    {
        $owed = match ($pool->fee_type) {
            FeeType::None => 0,
            FeeType::Flat => $pool->fee_cents,
            FeeType::PerGame => $pool->fee_cents * $gamesPlayed,
        };
        $debt = max(0, $owed - $depositedCents);

        return [
            'owed_cents' => $owed,
            'deposited_cents' => $depositedCents,
            'debt_cents' => $debt,
            'credit_cents' => max(0, $depositedCents - $owed),
            // Un partido pagado a medias cuenta como pendiente.
            'debt_games' => $pool->fee_type === FeeType::PerGame ? (int) ceil($debt / $pool->fee_cents) : null,
        ];
    }
}
