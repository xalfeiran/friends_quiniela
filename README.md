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

### Despliegue automático (hosting compartido, por FTP)

Cada push a `main` prueba el backend, compila el frontend y sube por FTP lo que cambió ([deploy.yml](.github/workflows/deploy.yml)).
Por FTP no se pueden ejecutar comandos, así que el cron del hosting migra la base en el minuto siguiente.
Mientras no exista la variable `FTP_SERVER`, el despliegue se omite. El hosting necesita FTP, cron, Apache o LiteSpeed y PHP 8.4.1 o superior.

1. En el hosting, crea una carpeta **fuera de `public_html`**, por ejemplo `/home/usuario/quiniela`, y pon ahí el `.env` de producción, con su `APP_KEY` (genera una con `php artisan key:generate --show`).
2. Apunta el dominio a la subcarpeta `public`: `/home/usuario/quiniela/public`. Nunca a la carpeta completa: expondría el `.env`.
3. En el panel, elige PHP 8.4 para el dominio y agrega este cron **cada minuto**, en lugar del de arriba. Si `php` es otra versión en consola, usa la ruta completa de PHP 8.4 las dos veces:

   ```
   cd /home/usuario/quiniela && php artisan quiniela:migrar && php artisan schedule:run
   ```

4. En GitHub, **Settings, Secrets and variables, Actions**:

| Tipo | Nombre | Valor |
|---|---|---|
| Secret | `FTP_USERNAME` | Usuario de FTP |
| Secret | `FTP_PASSWORD` | Contraseña de FTP |
| Variable | `FTP_SERVER_DIR` | La carpeta vista desde FTP, con diagonal final: `quiniela/` |
| Variable | `DEPLOY_URL` | `https://tu-dominio.com`, sin diagonal final |
| Variable | `FTP_SERVER` | Servidor FTP. Créala al final: activa el despliegue |

- FTP manda la contraseña y los archivos sin cifrar. Usa una cuenta de FTP solo para esto, limitada a la carpeta de la app y con una contraseña que no uses en otro lado (con esa cuenta, `FTP_SERVER_DIR` suele ser `./`). Si el hosting admite FTPS, cambia `protocol: ftp` por `ftps` en `deploy.yml`.
- El primer despliegue sube miles de archivos y tarda; los siguientes, solo los cambios. El sitio puede fallar un momento mientras suben.
- El `.env` y los datos de `storage/` del servidor no se tocan. Lo que el panel escriba en `public/.htaccess` se pierde cuando ese archivo cambia.
- Si una migración falla, el cron la reintenta cada minuto y los marcadores se detienen: revisa `storage/logs/laravel.log`.

**Primer administrador.** Sin consola en el servidor, crea la cuenta en tu computadora con `php artisan quiniela:admin tu@correo.com`, genera el SQL y ejecútalo en phpMyAdmin (la contraseña va cifrada):

```bash
cd backend && php artisan tinker --execute='$u = App\Models\User::firstWhere("email", "tu@correo.com"); $q = fn ($v) => DB::getPdo()->quote($v); echo "INSERT INTO users (name, email, password, is_admin) VALUES ({$q($u->name)}, {$q($u->email)}, {$q($u->password)}, 1);";'
```
