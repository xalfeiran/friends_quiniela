# Arquitectura

## Vista general

```mermaid
flowchart LR
  U[Celular o navegador] -->|tu-dominio.com| S[React, archivos estáticos]
  U -->|api.tu-dominio.com| L[Laravel]
  L --> D[(MySQL o PostgreSQL; SQLite en local)]
  L --> M[SMTP: recuperar contraseña]
  C[Cron, cada minuto] --> L
  L -->|cada hora, y cada minuto si hay juego| E[Marcador público de ESPN]
```

## Roles

| Acción | Administrador | Responsable | Participante |
|---|:-:|:-:|:-:|
| Crear quinielas y nombrar responsable | Sí | | |
| Corregir partidos y marcadores | Sí | | |
| Invitar, sacar participantes y registrar depósitos | Sí | En la suya | |
| Elegir ganadores | Solo si participa | Sí | Sí |
| Ver tabla, resultados y deudas | Todas | La suya | La suya |

El administrador es global (`users.is_admin`) y solo se nombra por consola. El responsable es por quiniela
(`pools.manager_id`), así que una persona puede ser responsable en una y participante en otra.

## Modelo de datos

```mermaid
erDiagram
  SEASONS ||--o{ ROUNDS : tiene
  ROUNDS ||--o{ GAMES : tiene
  TEAMS ||--o{ GAMES : "visitante / local"
  SEASONS ||--o{ POOLS : ""
  USERS |o--o{ POOLS : "es responsable"
  POOLS ||--o{ POOL_MEMBERS : ""
  USERS ||--o{ POOL_MEMBERS : ""
  POOL_MEMBERS ||--o{ PICKS : elige
  GAMES ||--o{ PICKS : ""
  POOL_MEMBERS ||--o{ DEPOSITS : entrega

  GAMES { datetime starts_at "UTC" string status int away_score int home_score string external_id bool auto_sync }
  POOLS { string invite_token string manager_token json round_points string fee_type int fee_cents int round_prize_cents }
  PICKS { int team_id "único por miembro y partido" }
  DEPOSITS { int amount_cents int recorded_by }
```

El calendario es compartido: un marcador se captura una vez y actualiza todas las quinielas.

## Reglas del juego

- **Cierre**: cada partido se cierra a las 12 de la noche del día anterior, hora del centro de México y según el reloj del
  servidor (`Game::closesAt`). Esa misma regla revela las predicciones ajenas, así que no hay un momento en que se pueda copiar y todavía elegir.
- **Equipos por definir**: un partido puede tener fecha y no equipos (`null`). Se ve, pero no admite predicciones ni marcador.
- **Puntos**: 1, 2, 5 y 10 por ronda; el administrador los ajusta al crear la quiniela. Con 0, la ronda no cuenta.
- **Empates**: comparten lugar (1, 1, 3). No hay desempate.
- **Bolsa**: la suma de las cuotas que se deben, estén pagadas o no. Primero salen los premios por ronda; el resto se reparte 70/30.
- **Premio por ronda**: para quien suma más puntos en cada ronda antes del Super Bowl. Si nadie suma, se queda en la bolsa final.
- **Empate en dinero**: en primero se reparten el 100% y no hay segundo; en segundo se reparten el 30%.
- **Costo**: por partido elegido, cuota única o sin costo. En "por partido", elegir ya genera el cargo aunque
  el partido no haya empezado; un partido pagado a medias cuenta como pendiente.

## Decisiones

| Decisión | Motivo | Costo |
|---|---|---|
| Se elige partido por partido, no un bracket completo | La NFL reacomoda los cruces después de comodines; un bracket fijo no encaja | Hay que volver a entrar en cada ronda |
| Puntos y deudas se calculan al leer, no se guardan | Corregir un marcador o un depósito corrige todo sin recalcular | Más trabajo por lectura; con miles de participantes por quiniela convendría caché |
| Puntos y costo no cambian después de crear la quiniela | Nadie cambia las reglas a medio juego | Un error obliga a borrarla y crearla de nuevo, solo posible sin predicciones ni depósitos |
| Un link reutilizable por quiniela | Se comparte en un grupo de WhatsApp | Quien lo reciba puede entrar; por eso se puede cambiar y sacar gente |
| Link de responsable de un solo uso | Da permisos | Si se pierde, el administrador genera otro |
| Sesión con cookie (Sanctum), no token en el navegador | JavaScript no puede leer la credencial | Frontend y API deben compartir el dominio raíz, y CORS solo admite `FRONTEND_URL` |
| Dinero en centavos enteros | Sin errores de redondeo | El frontend convierte |
| Marcadores de ESPN sin contrato | Gratis y sin clave; todo lo específico está en una sola clase | No es oficial: puede fallar sin aviso, por eso existe la captura a mano |
| Un partido cerrado nunca se reabre, ni si lo posponen | Las predicciones ajenas ya fueron visibles | Quien no eligió se queda sin elegir |
| Depósitos solo como registro | La app no cobra ni paga | El responsable captura a mano |

## API

| Método y ruta | Quién |
|---|---|
| `POST /login`, `/forgot-password`, `/reset-password` | Público |
| `GET /invitations/{token}`, `POST .../register` | Público con link |
| `POST /invitations/{token}/accept` | Con cuenta |
| `GET /me`, `POST /logout`, `GET /pools` | Con cuenta |
| `GET /pools/{id}`, `GET /pools/{id}/home` | Participante o administrador |
| `GET /pools/{id}/games`, `PUT .../games/{game}/pick` | Participante |
| `GET /pools/{id}/games/{game}/picks` | Participante, desde el cierre |
| `GET /pools/{id}/members`, `DELETE .../members/{member}`, `POST .../invite` | Responsable o administrador |
| `POST .../members/{member}/deposits`, `DELETE .../deposits/{deposit}` | Responsable o administrador |
| `GET, POST /admin/pools`, `DELETE /admin/pools/{id}`, `POST .../manager-invite` | Administrador |
| `GET, POST /admin/games`, `POST /admin/games/sync`, `PATCH, DELETE /admin/games/{id}` | Administrador |

Todas llevan el prefijo `/api`. Quien no pertenece a una quiniela recibe 404, no 403.

## Dónde está cada cosa

| Tema | Archivo |
|---|---|
| Tabla general | `backend/app/Services/Standings.php` |
| Premios | `backend/app/Services/Prizes.php` |
| Deuda y saldo | `backend/app/Services/Balance.php` |
| Últimos resultados y quién acertó | `backend/app/Services/RecentResults.php` |
| Traer marcadores | `backend/app/Services/SyncGames.php` y `EspnScoreboard.php` |
| Links de invitación | `backend/app/Http/Controllers/InvitationController.php` |
| Permisos por quiniela | `backend/app/Policies/PoolPolicy.php` |
| Pantallas | `frontend/src/pages/` |

## Lo que falta

1. **Recordatorios** por correo antes del cierre a quien no ha elegido.
2. **Temporada regular**: el modelo y los marcadores ya la admiten (`RoundKind::Regular`, posiciones 1 a 18); faltan las rondas en el seeder y su campo de puntos en la pantalla.
