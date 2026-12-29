<?php

// En producción la app React vive en otro dominio que la API: solo ella puede llamarla con la sesión.
return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => [rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/')],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 7200,
    'supports_credentials' => true,
];
