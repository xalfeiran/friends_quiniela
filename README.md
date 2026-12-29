# Quiniela

Quinielas grupales de futbol americano, pensadas para los playoffs.
API en Laravel 13 (`backend/`) y app en React 19 (`frontend/`). La arquitectura está en [docs/ARQUITECTURA.md](docs/ARQUITECTURA.md).

## Arrancar en local

Necesitas PHP 8.3 o superior con `pdo_sqlite`, Composer y Node 22.

```bash
# Terminal 1
cd backend
composer run setup                              # dependencias, .env, base SQLite, equipos y rondas
php artisan quiniela:admin tu@correo.com        # crea tu cuenta de administrador
php artisan serve

# Terminal 2
cd frontend
npm install
npm run dev                                     # http://localhost:5173
```

Usa siempre `http://localhost:5173`, no `127.0.0.1`: la sesión depende de ese dominio.

## Datos de prueba

```bash
cd backend
php artisan migrate:fresh --seed                # BORRA la base local
php artisan db:seed --class=DemoSeeder
```

Los partidos son inventados. Todas las cuentas usan la contraseña `password`:
`admin@example.com` (administrador), `ana@example.com` (responsable), `beto@`, `carla@` y `diego@example.com` (participantes).

## Primer uso

1. El administrador crea una quiniela en **Administración** y manda el link de responsable.
2. El responsable lo abre, crea su contraseña y comparte el link de **Participantes**.
3. Cada participante abre ese link, crea su contraseña y elige en **Predicciones**.
4. Los partidos y marcadores llegan solos (ver abajo). El administrador puede corregirlos o capturarlos en **Administración, Partidos**.
5. El responsable registra los depósitos en **Participantes**.

En local, los correos de recuperación no se envían: quedan escritos en `backend/storage/logs/laravel.log`.

## Marcadores automáticos

La fuente es el marcador público de ESPN: gratis y sin clave, pero **no oficial**, así que puede cambiar o dejar de responder sin aviso.
Si falla, el juego sigue y los marcadores se capturan a mano.

```bash
php artisan schedule:work            # en local, déjalo corriendo en otra terminal
php artisan quiniela:marcadores      # o actualiza una vez
```

- Cada hora busca cruces y horarios nuevos. Cada minuto consulta solo si hay un partido en juego.
- Un partido aparece cuando ya tiene los dos equipos y la hora confirmados.
- Lo que se captura a mano no se sobrescribe hasta pulsar "Volver a automático".

## Pruebas

```bash
cd backend && php artisan test
cd frontend && npm run build
```

## Producción

- Sirve `frontend/dist` y la API en el **mismo dominio**: `/api` y `/sanctum` van a Laravel, y cualquier otra ruta a `index.html`.
- En `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `FRONTEND_URL` (con `https://`), `SANCTUM_STATEFUL_DOMAINS` (sin `https://`), `SESSION_SECURE_COOKIE=true` y los datos de MySQL o PostgreSQL.
- Agrega el cron de los marcadores: `* * * * * cd /ruta/backend && php artisan schedule:run >> /dev/null 2>&1`.
- Configura `MAIL_*` con un proveedor SMTP; sin eso nadie puede recuperar su contraseña.
- Si hay un proxy o balanceador delante, configura `trustProxies` en `bootstrap/app.php`. Sin eso, todos comparten la IP del proxy en los límites de intentos.
- Ejecuta `php artisan migrate --seed --force`. El seeder base se puede repetir; `DemoSeeder` se niega a correr en producción.
