<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function json(mixed $payload, int $status = 200): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function data(mixed $data, int $status = 200, array $meta = []): void
    {
        $payload = ['data' => $data];
        if ($meta !== []) {
            $payload['meta'] = $meta;
        }
        self::json($payload, $status);
    }

    public static function error(string $code, string $message, int $status = 400, mixed $details = null): void
    {
        $err = [
            'code' => $code,
            'message' => $message,
        ];
        if ($details !== null) {
            $err['details'] = $details;
        }
        self::json(['error' => $err], $status);
    }

    public static function setCookie(
        string $name,
        string $value,
        int $ttlSeconds,
        bool $secure = false,
        string $sameSite = 'Lax'
    ): void {
        if (headers_sent()) {
            return;
        }
        setcookie($name, $value, [
            'expires' => $ttlSeconds > 0 ? time() + $ttlSeconds : time() - 3600,
            'path' => '/',
            'httponly' => true,
            'secure' => $secure,
            'samesite' => $sameSite,
        ]);
    }
}
