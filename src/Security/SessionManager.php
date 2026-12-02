<?php

declare(strict_types=1);

namespace App\Security;

use App\Exception\ApiException;
use RuntimeException;

final class SessionManager
{
    private const MAX_IDLE_SECONDS = 43200;

    public function __construct(private readonly bool $secureCookie)
    {
    }

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name('catalogo_session');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', (string) self::MAX_IDLE_SECONDS);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $this->secureCookie,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        if (!session_start()) {
            throw new RuntimeException('Não foi possível iniciar a sessão.');
        }

        if (isset($_SESSION['last_activity'])
            && time() - (int) $_SESSION['last_activity'] > self::MAX_IDLE_SECONDS) {
            if (!session_regenerate_id(true)) {
                throw new RuntimeException('Não foi possível renovar a sessão expirada.');
            }
            $_SESSION = [];
        }

        $_SESSION['last_activity'] = time();
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public function authenticate(int $userId): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('A sessão não foi iniciada.');
        }
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Não foi possível renovar a sessão.');
        }

        $_SESSION = [
            'user_id' => $userId,
            'last_activity' => time(),
            'csrf_token' => bin2hex(random_bytes(32)),
        ];

        return $_SESSION['csrf_token'];
    }

    public function userId(): ?int
    {
        $userId = $_SESSION['user_id'] ?? null;

        return is_int($userId) && $userId > 0 ? $userId : null;
    }

    public function csrfToken(): string
    {
        $token = $_SESSION['csrf_token'] ?? null;
        if (!is_string($token)) {
            throw new RuntimeException('O token CSRF da sessão está indisponível.');
        }

        return $token;
    }

    public function createGoogleNonce(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('A sessão não foi iniciada.');
        }

        $nonces = $_SESSION['google_nonces'] ?? [];
        if (!is_array($nonces)) {
            $nonces = [];
        }
        foreach ($nonces as $nonce => $createdAt) {
            if (!is_int($createdAt) || $createdAt < time() - 600) {
                unset($nonces[$nonce]);
            }
        }
        while (count($nonces) >= 5) {
            array_shift($nonces);
        }

        $nonce = bin2hex(random_bytes(32));
        $nonces[$nonce] = time();
        $_SESSION['google_nonces'] = $nonces;

        return $nonce;
    }

    public function hasGoogleNonce(string $nonce): bool
    {
        $nonces = $_SESSION['google_nonces'] ?? [];
        $createdAt = is_array($nonces) ? ($nonces[$nonce] ?? null) : null;
        return is_int($createdAt) && $createdAt >= time() - 600;
    }

    public function consumeGoogleNonce(string $nonce): void
    {
        $nonces = $_SESSION['google_nonces'] ?? [];
        if (!is_array($nonces) || !$this->hasGoogleNonce($nonce)) {
            throw new ApiException(401, 'Não foi possível validar a conta Google.', 'invalid_google_token');
        }

        unset($nonces[$nonce]);
        $_SESSION['google_nonces'] = $nonces;
    }

    public function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $_SESSION = [];
        $parameters = session_get_cookie_params();
        $cookie = [
            'expires' => time() - 42000,
            'path' => $parameters['path'],
            'secure' => $parameters['secure'],
            'httponly' => $parameters['httponly'],
            'samesite' => $parameters['samesite'] ?? 'Lax',
        ];
        if ($parameters['domain'] !== '') {
            $cookie['domain'] = $parameters['domain'];
        }
        setcookie(session_name(), '', $cookie);
        session_destroy();
    }
}
