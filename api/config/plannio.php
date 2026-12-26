<?php

// Configuración de Plannio. Los valores de plataforma vienen del panel «Integraciones»
// (tabla platform_integrations); este archivo da los valores por defecto y los del .env.

return [
    'domain' => env('APP_URL', 'http://localhost:8000'),
    // Dominios (nunca fijos en el código)
    'urls' => [
        'site' => env('PLANNIO_SITE_URL', 'http://localhost:3000'),
        'app' => env('PLANNIO_APP_URL', 'http://localhost:3000'),
        'portal_suffix' => env('PLANNIO_PORTAL_SUFFIX'),          // p. ej. «.plannio.pe»
        'smartlinks' => env('PLANNIO_SMARTLINKS_URL', 'http://localhost:3000/l'),
        'blog' => env('PLANNIO_BLOG_URL'),
    ],
    'token_key' => env('PLANNIO_TOKEN_KEY', ''),
    // Intentos de ingreso en 15 minutos para un mismo correo e IP (5 por defecto; solo se sube en un entorno de pruebas automáticas).
    'login_max_attempts' => (int) env('PLANNIO_LOGIN_MAX_ATTEMPTS', 5),
    // Cuentas de demostración: solo local/testing/staging y con la bandera encendida.
    'demo' => [
        'accounts_enabled' => (bool) env('PLANNIO_DEMO_ACCOUNTS_ENABLED', false),
        'password' => env('PLANNIO_DEMO_PASSWORD'),
        'allowed_envs' => ['local', 'testing', 'staging'],
    ],
    'payments' => ['mode' => env('PLANNIO_PAYMENTS_MODE', 'demo')],  // pasarela pendiente de decisión
    'pdf' => ['gotenberg_url' => env('GOTENBERG_URL')],
    'sql_path' => env('PLANNIO_SQL_PATH', base_path('../database')),
    'default_timezone' => env('PLANNIO_DEFAULT_TIMEZONE', 'America/Lima'),
    'force_fake_connectors' => (bool) env('PLANNIO_FORCE_FAKE_CONNECTORS', true),

    'publishing' => [
        'max_attempts' => 5,
        'base_delay_seconds' => 60,      // 1 min, 3 min, 9 min, 27 min, 81 min…
        'multiplier' => 3,
        'max_delay_seconds' => 7200,     // nunca más de 2 horas entre intentos
        'jitter_ratio' => 0.2,           // ±20 % para no reintentar todos a la vez
        'dispatch_every_minutes' => 1,
        'stuck_after_minutes' => 10,     // «publishing» sin respuesta: pasa a revisión de una persona
    ],

    'tokens' => [
        'warn_days_before' => 7,         // a partir de aquí se marca «por vencer» y acción administrativa
        'check_every_hours' => 6,
    ],

    'sync' => [
        'metrics_every_hours' => 4,      // «varias veces al día»
        'lookback_days' => 3,            // vuelve a pedir los últimos días por el retraso de cada red
    ],

    'ai' => [
        'fake' => (bool) env('PLANNIO_AI_FAKE', true),
        'analyses_per_brand_per_month' => 4,
        'default_provider' => 'anthropic',
    ],

    'platforms' => [
        'meta' => [
            'client_id' => env('META_CLIENT_ID'),
            'client_secret' => env('META_CLIENT_SECRET'),
            'api_version' => env('META_API_VERSION'),
            'authorize_url' => 'https://www.facebook.com/{version}/dialog/oauth',
        ],
        'google' => [
            'client_id' => env('GOOGLE_CLIENT_ID'),
            'client_secret' => env('GOOGLE_CLIENT_SECRET'),
            'authorize_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'ads_login_customer_id' => env('GOOGLE_ADS_LOGIN_CUSTOMER_ID'),
        ],
        'tiktok' => [
            'client_key' => env('TIKTOK_CLIENT_KEY'),
            'client_secret' => env('TIKTOK_CLIENT_SECRET'),
            'authorize_url' => 'https://www.tiktok.com/v2/auth/authorize/',
        ],
        'linkedin' => [
            'client_id' => env('LINKEDIN_CLIENT_ID'),
            'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
            'api_version' => env('LINKEDIN_API_VERSION'),
            'authorize_url' => 'https://www.linkedin.com/oauth/v2/authorization',
        ],
        'canva' => [
            'client_id' => env('CANVA_CLIENT_ID'),
            'client_secret' => env('CANVA_CLIENT_SECRET'),
            'authorize_url' => 'https://www.canva.com/api/oauth/authorize',
        ],
    ],
];
