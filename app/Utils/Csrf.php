<?php

declare(strict_types=1);

namespace App\Utils;

use flight\Session;

/**
 * Jeton CSRF stocké en session, à mettre dans un champ caché "csrf_token".
 */
class Csrf
{
    /** @var Session */
    private $session;

    public function __construct(Session $session)
    {
        $this->session = $session;
    }

    public function token(): string
    {
        $token = $this->session->get('csrf_token');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set('csrf_token', $token);
        }
        return $token;
    }

    public function verifier(string $envoye): bool
    {
        $attendu = $this->session->get('csrf_token');
        return is_string($attendu) && $attendu !== '' && hash_equals($attendu, $envoye);
    }
}
