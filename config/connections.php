<?php

declare(strict_types=1);

/**
 * Preconfigured local database servers.
 * Passwords are NEVER stored here; users authenticate through the login UI.
 */
return [
    'xampp-mariadb' => [
        'id' => 'xampp-mariadb',
        'name' => 'XAMPP MariaDB',
        'driver' => 'mariadb',
        'host' => '127.0.0.1',
        'port' => 3306,
        'default_database' => '',
        'charset' => 'utf8mb4',
        'readonly' => false,
    ],
    'system-mariadb' => [
        'id' => 'system-mariadb',
        'name' => 'System MariaDB',
        'driver' => 'mariadb',
        'host' => '127.0.0.1',
        'port' => 3307,
        'default_database' => '',
        'charset' => 'utf8mb4',
        'readonly' => false,
    ],
    'postgres-main' => [
        'id' => 'postgres-main',
        'name' => 'PostgreSQL Main',
        'driver' => 'pgsql',
        'host' => '127.0.0.1',
        'port' => 5432,
        'default_database' => 'postgres',
        'charset' => 'UTF8',
        'readonly' => false,
    ],
    'postgres-bb-studio' => [
        'id' => 'postgres-bb-studio',
        'name' => 'BB-Studio PostgreSQL',
        'driver' => 'pgsql',
        'host' => '127.0.0.1',
        'port' => 47820,
        'default_database' => 'bb_studio',
        'charset' => 'UTF8',
        'readonly' => false,
    ],
];
