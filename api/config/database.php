<?php

// Dos conexiones a la misma base:
//  - pgsql:    usuario que hereda de plannio_app (SIN BYPASSRLS). API y trabajadores de agencia.
//  - platform: usuario que hereda de plannio_platform. Solo consola, sitio público, despachador y revisión de accesos.
$pg = fn (string $userEnv, string $passEnv, string $userDefault) => [
    'driver' => 'pgsql',
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '5432'),
    'database' => env('DB_DATABASE', 'plannio'),
    'username' => env($userEnv, $userDefault),
    'password' => env($passEnv, ''),
    'charset' => 'utf8',
    'prefix' => '',
    'prefix_indexes' => true,
    'search_path' => 'public',
    'sslmode' => env('DB_SSLMODE', 'prefer'),
];

return [
    'default' => 'pgsql',
    'connections' => [
        'pgsql' => $pg('DB_USERNAME', 'DB_PASSWORD', 'plannio_api'),
        'platform' => $pg('DB_PLATFORM_USERNAME', 'DB_PLATFORM_PASSWORD', 'plannio_console'),
    ],
    'migrations' => ['table' => 'migrations', 'update_date_on_publish' => true],
    'redis' => [
        'client' => env('REDIS_CLIENT', 'phpredis'),
        'options' => ['prefix' => env('REDIS_PREFIX', 'plannio_')],
        'default' => ['host' => env('REDIS_HOST', '127.0.0.1'), 'password' => env('REDIS_PASSWORD'), 'port' => env('REDIS_PORT', '6379'), 'database' => env('REDIS_DB', '0')],
        'cache' => ['host' => env('REDIS_HOST', '127.0.0.1'), 'password' => env('REDIS_PASSWORD'), 'port' => env('REDIS_PORT', '6379'), 'database' => env('REDIS_CACHE_DB', '1')],
    ],
];
