<?php

return [
    // Permite evitar colisiones con otros paquetes de traducciones.
    'translation_namespace' => 'policies',

    // Estos valores se aplican a las cargas nuevas. Cada versión conserva su ubicación.
    'disk' => env('POLICIES_DISK', 'local'),
    'directory' => env('POLICIES_DIRECTORY', 'policies'),
    'max_size_kb' => env('POLICIES_MAX_SIZE_KB', 10240),
];
