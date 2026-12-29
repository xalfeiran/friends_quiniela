<?php

namespace App\Console\Commands;

use App\Services\SyncGames;
use Illuminate\Console\Command;
use Throwable;

class SyncScores extends Command
{
    protected $signature = 'quiniela:marcadores {--live : Solo si hay partidos en juego}';

    protected $description = 'Trae partidos y marcadores del proveedor';

    public function handle(SyncGames $sync): int
    {
        try {
            $changed = $sync->run(liveOnly: (bool) $this->option('live'));
        } catch (Throwable $e) {
            // Se reintenta en la siguiente vuelta; mientras tanto se puede capturar a mano.
            report($e);
            $this->error('No se pudieron traer los marcadores: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info("Partidos actualizados: {$changed}");

        return self::SUCCESS;
    }
}
