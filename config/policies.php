<?php

return [
    // Permite evitar colisiones con otros paquetes de traducciones.
    'translation_namespace' => 'policies',

    // Estos valores se aplican a las cargas nuevas. Cada versión conserva su ubicación.
    'disk' => env('POLICIES_DISK', 'local'),
    'directory' => env('POLICIES_DIRECTORY', 'policies'),
    'max_size_kb' => env('POLICIES_MAX_SIZE_KB', 10240),

    // Solo se conservan los datos que la aplicación entrega explícitamente.
    'record_ip' => env('POLICIES_RECORD_IP', false),
    'record_user_agent' => env('POLICIES_RECORD_USER_AGENT', false),
];
