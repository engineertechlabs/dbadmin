<?php

declare(strict_types=1);

return [
    'app_name' => 'Unified DB Admin',
    'version' => '1.0.0',
    'base_url' => (static function (): string {
        $envBase = getenv('UDA_BASE_URL');
        if ($envBase !== false) {
            return rtrim((string) $envBase, '/');
        }
        if (PHP_SAPI === 'cli-server') {
            return '';
        }
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        if ($script !== '') {
            $dir = str_replace('\\', '/', dirname($script));
            if (str_ends_with($dir, '/public')) {
                $dir = substr($dir, 0, -7);
            }
            $dir = rtrim($dir, '/');
            return $dir === '' ? '' : $dir;
        }
        return '/dbadmin';
    })(),
    'localhost_only' => true,
    'allowed_ips' => ['127.0.0.1', '::1'],
    'session' => [
        'name' => 'UNIFIED_DBADMIN_SESSID',
        'cookie_httponly' => true,
        'cookie_samesite' => 'Strict',
        'idle_timeout' => 3600,
    ],
    'paths' => [
        'root' => dirname(__DIR__),
        'views' => dirname(__DIR__) . '/resources/views',
        'storage' => dirname(__DIR__) . '/storage',
        'logs' => dirname(__DIR__) . '/storage/logs',
        'connections' => dirname(__DIR__) . '/storage/connections',
        'tmp' => dirname(__DIR__) . '/storage/tmp',
    ],
    'protected_databases' => [
        'mariadb' => ['information_schema', 'mysql', 'performance_schema', 'sys'],
        'pgsql' => ['template0', 'template1'],
    ],
    'pagination' => [
        'default_limit' => 25,
        'max_limit' => 500,
    ],
];
