<?php

declare(strict_types=1);

$rootDir = dirname(__DIR__);
require_once $rootDir . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register($rootDir);

$app = new \App\Core\Application($rootDir);
$app->run();
