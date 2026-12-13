<?php

declare(strict_types=1);

/**
 * Default template database server connections.
 * Starts empty so each user adds only their own servers via the UI (/connections)
 * or via an optional gitignored config/connections.local.php file.
 * Passwords are NEVER stored here.
 */
$defaults = [];

$localFile = __DIR__ . '/connections.local.php';
if (is_file($localFile)) {
    $local = require $localFile;
    if (is_array($local)) {
        return array_replace($defaults, $local);
    }
}

return $defaults;
