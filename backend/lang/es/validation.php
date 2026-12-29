<?php

// Solo las reglas que usa la API; las demás caen al inglés del framework.
return [
    'array' => 'El campo :attribute no tiene el formato esperado.',
    'between' => ['numeric' => 'El campo :attribute debe estar entre :min y :max.'],
    'date' => 'El campo :attribute no es una fecha válida.',
    'different' => 'El campo :attribute debe ser distinto de :other.',
    'email' => 'Escribe un correo válido.',
    'enum' => 'El valor de :attribute no es válido.',
    'exists' => 'El valor de :attribute no existe.',
    'integer' => 'El campo :attribute debe ser un número entero.',
    'lowercase' => 'El campo :attribute debe ir en minúsculas.',
    'max' => ['string' => 'El campo :attribute admite hasta :max caracteres.'],
    'min' => ['string' => 'El campo :attribute necesita al menos :min caracteres.'],
    'required' => 'Falta el campo :attribute.',
    'required_if' => 'Falta el campo :attribute.',
    'string' => 'El campo :attribute debe ser texto.',
    'unique' => 'Ya hay una cuenta con ese :attribute.',

    'attributes' => [
        'name' => 'nombre',
        'email' => 'correo',
        'password' => 'contraseña',
        'fee_type' => 'tipo de costo',
        'fee_cents' => 'costo',
        'amount_cents' => 'monto',
        'total' => 'total de puntos',
        'round_id' => 'ronda',
        'round_points.*' => 'puntos por ronda',
        'away_team_id' => 'visitante',
        'home_team_id' => 'local',
        'starts_at' => 'fecha y hora',
        'away_score' => 'marcador visitante',
        'home_score' => 'marcador local',
        'status' => 'estado',
        'team_id' => 'equipo',
    ],
];
