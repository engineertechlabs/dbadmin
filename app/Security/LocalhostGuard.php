<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Request;

/**
 * Restricts access to localhost by default for local development safety.
 */
final class LocalhostGuard
{
    /** @param string[] $allowedIps */
    public static function check(Request $request, array $allowedIps = ['127.0.0.1', '::1']): bool
    {
        $ip = $request->clientIp();
        if ($ip === '') {
            return PHP_SAPI === 'cli';
        }
        return in_array($ip, $allowedIps, true);
    }
}
