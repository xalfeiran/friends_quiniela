<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Límites con nombre: "throttle:10,1" comparte un solo contador por IP entre todas las
        // rutas públicas, y una oficina entera suele salir por la misma IP.
        $email = fn (Request $request) => Str::lower((string) $request->string('email'));
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('cuenta|'.$email($request).'|'.$request->ip()),
            Limit::perMinute(60)->by('ip|'.$request->ip()),
        ]);
        RateLimiter::for('password', fn (Request $request) => [
            Limit::perMinute(5)->by('cuenta|'.$email($request).'|'.$request->ip()),
            Limit::perMinute(30)->by('ip|'.$request->ip()),
        ]);
        RateLimiter::for('invitations', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        ResetPassword::toMailUsing(function (object $user, string $token) {
            $url = config('app.frontend_url').'/restablecer/'.$token.'?'.http_build_query(['email' => $user->getEmailForPasswordReset()]);

            return (new MailMessage)
                ->subject('Recupera tu contraseña')
                ->greeting("Hola, {$user->name}")
                ->line('Pediste cambiar la contraseña de tu cuenta de la quiniela.')
                ->action('Crear contraseña nueva', $url)
                ->line('El link vence en 60 minutos. Si no lo pediste, ignora este correo.')
                ->salutation('Quiniela');
        });
    }
}
