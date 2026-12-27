<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class HttpException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly mixed $details = null,
    ) {
        parent::__construct($message, $status);
    }

    public static function badRequest(string $message, string $code = 'BAD_REQUEST', mixed $details = null): self
    {
        return new self(400, $code, $message, $details);
    }

    public static function unauthorized(string $message = 'Authentication required.', string $code = 'UNAUTHORIZED'): self
    {
        return new self(401, $code, $message);
    }

    public static function forbidden(string $message = 'Access denied.', string $code = 'FORBIDDEN'): self
    {
        return new self(403, $code, $message);
    }

    public static function notFound(string $message = 'Resource not found.', string $code = 'NOT_FOUND'): self
    {
        return new self(404, $code, $message);
    }

    public static function conflict(string $message, string $code = 'CONFLICT', mixed $details = null): self
    {
        return new self(409, $code, $message, $details);
    }

    public static function unprocessable(string $message, string $code = 'VALIDATION_ERROR', mixed $details = null): self
    {
        return new self(422, $code, $message, $details);
    }
}
