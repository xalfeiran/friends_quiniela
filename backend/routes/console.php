<?php

use Illuminate\Support\Facades\Schedule;

// Requiere el cron de Laravel: * * * * * php artisan schedule:run
Schedule::command('quiniela:marcadores')->hourly();            // cruces y horarios nuevos
Schedule::command('quiniela:marcadores --live')->everyMinute(); // no consulta nada si no hay juego
