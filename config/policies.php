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

    // Rutas de lectura. Desactivar la vista integrada no impide descargar el PDF.
    'web' => [
        'enabled' => env('POLICIES_WEB_ENABLED', true),
        'prefix' => env('POLICIES_WEB_PREFIX', 'policies'),
        'middleware' => ['web'],
        'inline_pdf' => env('POLICIES_WEB_INLINE_PDF', true),
    ],

    // Los grupos privados requieren activación explícita y el guard de la aplicación.
    'api' => [
        'enabled' => env('POLICIES_API_ENABLED', false),
        'prefix' => env('POLICIES_API_PREFIX', 'api/policies'),
        'public' => [
            'enabled' => env('POLICIES_API_PUBLIC_ENABLED', true),
            'middleware' => ['api'],
        ],
        'acceptances' => [
            'enabled' => env('POLICIES_API_ACCEPTANCES_ENABLED', false),
            'middleware' => ['api'],
        ],
        'admin' => [
            'enabled' => env('POLICIES_API_ADMIN_ENABLED', false),
            'middleware' => ['api'],
        ],
    ],
];
