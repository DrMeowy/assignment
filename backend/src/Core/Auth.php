<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class Auth
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly array $sessionConfig,
    ) {
    }

    public function sessionCookieName(): string
    {
        return (string) $this->sessionConfig['cookie_name'];
    }

    public function guestCookieName(): string
    {
        return (string) $this->sessionConfig['guest_cookie_name'];
    }

    /** @return array<string, mixed>|null */
    public function resolveUser(Request $request): ?array
    {
        $rawToken = $request->cookie($this->sessionCookieName());
        if ($rawToken === null) {
            $authHeader = $request->header('authorization');
            if ($authHeader !== null && str_starts_with($authHeader, 'Bearer ')) {
                $rawToken = trim(substr($authHeader, 7));
            }
        }
        if ($rawToken === null || $rawToken === '') {
            return null;
        }

        $tokenHash = Crypto::hashToken($rawToken);
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.email, u.display_name, u.role, u.avatar_url, u.created_at, s.id AS session_id
             FROM user_sessions s
             INNER JOIN users u ON u.id = s.user_id
             WHERE s.token_hash = :hash AND s.expires_at > :now
             LIMIT 1'
        );
        $stmt->execute([
            ':hash' => $tokenHash,
            ':now' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return array<string, mixed> */
    public function requireUser(Request $request): array
    {
        $user = $request->user ?? $this->resolveUser($request);
        if ($user === null) {
            throw HttpException::unauthorized('Please sign in to continue.');
        }
        $request->user = $user;
        return $user;
    }

    public function createSession(int $userId, Request $request): string
    {
        $rawToken = Crypto::randomToken(32);
        $tokenHash = Crypto::hashToken($rawToken);
        $ttl = (int) $this->sessionConfig['ttl_seconds'];
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $expires = gmdate('Y-m-d\TH:i:s\Z', time() + $ttl);

        $stmt = $this->pdo->prepare(
            'INSERT INTO user_sessions (token_hash, user_id, ip_address, user_agent, expires_at, created_at)
             VALUES (:hash, :uid, :ip, :ua, :exp, :now)'
        );
        $stmt->execute([
            ':hash' => $tokenHash,
            ':uid' => $userId,
            ':ip' => $request->ip(),
            ':ua' => $request->userAgent(),
            ':exp' => $expires,
            ':now' => $now,
        ]);

        Response::setCookie(
            $this->sessionCookieName(),
            $rawToken,
            $ttl,
            (bool) $this->sessionConfig['cookie_secure'],
            (string) $this->sessionConfig['cookie_samesite']
        );

        return $rawToken;
    }

    public function destroySession(Request $request): void
    {
        $rawToken = $request->cookie($this->sessionCookieName());
        if ($rawToken !== null) {
            $stmt = $this->pdo->prepare('DELETE FROM user_sessions WHERE token_hash = :hash');
            $stmt->execute([':hash' => Crypto::hashToken($rawToken)]);
        }

        Response::setCookie(
            $this->sessionCookieName(),
            '',
            0,
            (bool) $this->sessionConfig['cookie_secure'],
            (string) $this->sessionConfig['cookie_samesite']
        );
    }

    public function getGuestTokenHash(Request $request): ?string
    {
        $raw = $request->cookie($this->guestCookieName());
        return $raw !== null ? Crypto::hashToken($raw) : null;
    }

    public function ensureGuestTokenHash(Request $request): string
    {
        $existing = $request->cookie($this->guestCookieName());
        if ($existing !== null) {
            return Crypto::hashToken($existing);
        }

        $raw = Crypto::randomToken(32);
        Response::setCookie(
            $this->guestCookieName(),
            $raw,
            (int) $this->sessionConfig['guest_ttl_seconds'],
            (bool) $this->sessionConfig['cookie_secure'],
            (string) $this->sessionConfig['cookie_samesite']
        );
        return Crypto::hashToken($raw);
    }

    public function clearGuestCookie(): void
    {
        Response::setCookie(
            $this->guestCookieName(),
            '',
            0,
            (bool) $this->sessionConfig['cookie_secure'],
            (string) $this->sessionConfig['cookie_samesite']
        );
    }
}
