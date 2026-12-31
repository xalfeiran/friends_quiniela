# Quiniela

Quinielas grupales de futbol americano, pensadas para los playoffs.
API en Laravel 13 (`backend/`) y app en React 19 (`frontend/`). La arquitectura está en [docs/ARQUITECTURA.md](docs/ARQUITECTURA.md).

## Arrancar en local

Necesitas PHP 8.4.1 o superior con `pdo_sqlite`, Composer y Node 22.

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

## Calendario con equipos por definir

Carga los 13 partidos de playoffs con fecha y hora, y los equipos como "TBD". Se puede repetir: no duplica.

```bash
cd backend && php artisan db:seed --class=PlayoffScheduleSeeder --force
```

Los equipos se llenan solos cuando el proveedor los confirma, o a mano en **Administración, Partidos**. Hasta entonces nadie puede elegir en ese partido.
Las horas son las publicadas al 30 de diciembre de 2026 y pueden cambiar. Si hay partidos de prueba en la base, bórralos antes.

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

- El frontend va en `https://tu-dominio.com` y la API en un subdominio, `https://api.tu-dominio.com`. Tienen que compartir el dominio raíz: con dominios distintos no funciona la sesión.
- El subdominio de la API apunta a `backend/public`, nunca a `backend/`: expondría el `.env`.
- En el `.env` de la API:

  ```
  APP_ENV=production
  APP_DEBUG=false
  APP_URL=https://api.tu-dominio.com
  FRONTEND_URL=https://tu-dominio.com
  SANCTUM_STATEFUL_DOMAINS=tu-dominio.com
  SESSION_DOMAIN=.tu-dominio.com
  SESSION_SECURE_COOKIE=true
  ```

  más los datos de MySQL o PostgreSQL. `FRONTEND_URL` debe ser exactamente la dirección que ve la gente; si usas `www`, redirige una a la otra.
- La cookie de sesión llega a todos los subdominios de `tu-dominio.com`: no alojes ahí sitios de terceros.
- Agrega el cron de los marcadores: `* * * * * cd /ruta/backend && php artisan schedule:run >> /dev/null 2>&1`.
- Configura `MAIL_*` con un proveedor SMTP; sin eso nadie puede recuperar su contraseña.
- Si hay un proxy o balanceador delante, configura `trustProxies` en `bootstrap/app.php`. Sin eso, todos comparten la IP del proxy en los límites de intentos.
- Ejecuta `php artisan migrate --seed --force`. El seeder base se puede repetir; `DemoSeeder` se niega a correr en producción.

### Despliegue automático del frontend (FTP)

Cada push a `main` compila el frontend y sube por FTP lo que cambió ([deploy.yml](.github/workflows/deploy.yml)). El backend **no** se despliega solo.
Mientras no exista la variable `FTP_SERVER`, el despliegue se omite.

La carpeta del frontend solo lleva el resultado de la compilación; su `.htaccess` manda todas las rutas a `index.html`.

En GitHub, **Settings, Secrets and variables, Actions**:

| Tipo | Nombre | Valor |
|---|---|---|
| Secret | `FTP_USERNAME` | Usuario de FTP |
| Secret | `FTP_PASSWORD` | Contraseña de FTP |
| Variable | `API_URL` | `https://api.tu-dominio.com` |
| Variable | `FTP_SERVER_DIR` | La carpeta del frontend vista desde FTP, con diagonal final: `public_html/` |
| Variable | `FTP_SERVER` | Servidor FTP. Créala al final: activa el despliegue |

FTP manda la contraseña y los archivos sin cifrar. Usa una cuenta de FTP solo para esto, limitada a esa carpeta (`FTP_SERVER_DIR` suele ser entonces `./`) y con una contraseña que no uses en otro lado. Si el hosting admite FTPS, cambia `protocol: ftp` por `ftps` en `deploy.yml`.

### Backend sin consola

El backend se sube a mano: la carpeta `backend/` después de `composer install --no-dev`, sin tu `.env` ni tu base local. Pide PHP 8.4.1 o superior.
Si el hosting no tiene consola, ejecuta `php artisan migrate --seed --force` con un cron temporal en cada versión que traiga migraciones, y bórralo al terminar.

**Primer administrador.** Sin consola en el servidor, crea la cuenta en tu computadora con `php artisan quiniela:admin tu@correo.com`, genera el SQL y ejecútalo en phpMyAdmin (la contraseña va cifrada):

```bash
cd backend && php artisan tinker --execute='$u = App\Models\User::firstWhere("email", "tu@correo.com"); $q = fn ($v) => DB::getPdo()->quote($v); echo "INSERT INTO users (name, email, password, is_admin) VALUES ({$q($u->name)}, {$q($u->email)}, {$q($u->password)}, 1);";'
```
