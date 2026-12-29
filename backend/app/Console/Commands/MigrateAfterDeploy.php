<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Por FTP no se pueden ejecutar comandos: el cron llama a este cada minuto y migra una vez por despliegue.
 *
 * No usa caché ni candados de Laravel porque en el primer despliegue sus tablas todavía no existen.
 */
class MigrateAfterDeploy extends Command
{
    protected $signature = 'quiniela:migrar';

    protected $description = 'Migra la base si terminó de subirse una versión nueva';

    public function handle(): int
    {
        // Lo sube deploy.yml al final, cuando ya están todos los demás archivos.
        $state = base_path('.quiniela-deploy.json');
        $done = storage_path('app/private/deploy-migrated');

        $contents = is_file($state) ? (string) file_get_contents($state) : '';
        if (! json_validate($contents)) {
            return self::SUCCESS; // en local no existe; a medio subir está incompleto
        }
        $version = hash('sha256', $contents);
        if (is_file($done) && file_get_contents($done) === $version) {
            return self::SUCCESS;
        }

        $lock = fopen(storage_path('framework/deploy.lock'), 'c');
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->warn('Ya hay una migración en curso.');

            return self::FAILURE;
        }

        $exit = $this->call('migrate', ['--seed' => true, '--force' => true]);
        if ($exit === self::SUCCESS) {
            file_put_contents($done, $version);
        }

        return $exit;
    }
}
