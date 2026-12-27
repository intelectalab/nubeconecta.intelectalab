<?php

declare(strict_types=1);

// La suite completa corre en un solo proceso (cada test siembra IdentitySeeder); 128 MB no
// alcanzan. Se fija aquí, antes de todo, para garantizarlo pase como pase el runner de pruebas.
$current = (string) ini_get('memory_limit');
if ($current !== '-1' && stripos($current, 'g') === false && (int) $current < 512) {
    ini_set('memory_limit', '512M');
}

// Compose's runtime queue/cache settings must not leak into isolated tests.
foreach ([
    'APP_ENV' => 'testing',
    'CACHE_STORE' => 'array',
    'QUEUE_CONNECTION' => 'sync',
] as $name => $value) {
    putenv("{$name}={$value}");
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}

require dirname(__DIR__).'/vendor/autoload.php';
