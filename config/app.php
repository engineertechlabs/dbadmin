<?php

declare(strict_types=1);

$rootDir = dirname(__DIR__);
$storageDir = (static function () use ($rootDir): string {
    $envDir = getenv('UDA_STORAGE_DIR');
    if ($envDir !== false && $envDir !== '') {
        return rtrim((string) $envDir, '/\\');
    }

    $localStorage = $rootDir . '/storage';
    $canUse = static function (string $base): bool {
        $probeDir = $base . '/connections';
        if (!is_dir($probeDir)) {
            if (!@mkdir($probeDir, 0770, true) && !is_dir($probeDir)) {
                return false;
            }
        }
        return is_writable($probeDir);
    };

    if ($canUse($localStorage)) {
        return $localStorage;
    }

    $hash = substr(md5($rootDir), 0, 10);
    $candidates = [];
    if (PHP_OS_FAMILY === 'Windows') {
        $localApp = getenv('LOCALAPPDATA');
        if (is_string($localApp) && $localApp !== '') {
            $candidates[] = rtrim($localApp, '/\\') . '/dbadmin/storage-' . $hash;
        }
    } else {
        $xdg = getenv('XDG_DATA_HOME');
        if (is_string($xdg) && $xdg !== '') {
            $candidates[] = rtrim($xdg, '/') . '/dbadmin/storage-' . $hash;
        }
        if (is_dir('/var/tmp') && is_writable('/var/tmp')) {
            $candidates[] = '/var/tmp/unified-dbadmin-' . $hash;
        }
    }
    $candidates[] = rtrim(sys_get_temp_dir(), '/\\') . '/unified-dbadmin-' . $hash;

    foreach ($candidates as $cand) {
        if (!is_dir($cand . '/connections')) {
            @mkdir($cand . '/connections', 0700, true);
            @chmod($cand, 0700);
            @chmod($cand . '/connections', 0700);
        }
        if (is_dir($cand . '/connections') && is_writable($cand . '/connections')) {
            return $cand;
        }
    }

    return $localStorage;
})();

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
        'root' => $rootDir,
        'views' => $rootDir . '/resources/views',
        'storage' => $storageDir,
        'logs' => $storageDir . '/logs',
        'connections' => $storageDir . '/connections',
        'tmp' => $storageDir . '/tmp',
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
