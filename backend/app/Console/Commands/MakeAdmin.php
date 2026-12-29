<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakeAdmin extends Command
{
    protected $signature = 'quiniela:admin {email} {--revoke : Quitar el permiso}';

    protected $description = 'Nombra a un administrador; crea la cuenta si no existe';

    public function handle(): int
    {
        $email = mb_strtolower($this->argument('email'));
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            if ($this->option('revoke')) {
                $this->error('No hay ninguna cuenta con ese correo.');

                return self::FAILURE;
            }
            $name = (string) $this->ask('Nombre');
            $password = (string) $this->secret('Contraseña (mínimo 8 caracteres)');
            if ($name === '' || mb_strlen($password) < 8) {
                $this->error('Hace falta un nombre y una contraseña de al menos 8 caracteres.');

                return self::FAILURE;
            }
            $user = new User(compact('name', 'email', 'password'));
        }

        $user->forceFill(['is_admin' => ! $this->option('revoke')])->save();
        $this->info($user->is_admin ? "{$email} ya es administrador." : "{$email} ya no es administrador.");

        return self::SUCCESS;
    }
}
