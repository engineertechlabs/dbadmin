<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Request;

/**
 * CSRF token manager using cryptographically random tokens and hash_equals.
 */
final class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    public function __construct(private Session $session)
    {
    }

    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);
        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::SESSION_KEY, $token);
        }
        return $token;
    }

    public function verify(Request $request): bool
    {
        $expected = $this->session->get(self::SESSION_KEY);
        if (!is_string($expected) || $expected === '') {
            return false;
        }
        $provided = (string) ($request->post('_csrf') ?: $request->header('X-CSRF-Token'));
        if ($provided === '') {
            return false;
        }
        return hash_equals($expected, $provided);
    }
}
