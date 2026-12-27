<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    /** @var array<string, mixed>|null */
    private ?array $parsedBody = null;

    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     * @param array<string, string> $params
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $headers,
        public readonly array $cookies,
        private readonly string $rawBody,
        public array $params = [],
        public ?array $user = null,
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = rtrim($path, '/') ?: '/';

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = (string) $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        $rawBody = file_get_contents('php://input') ?: '';

        return new self(
            method: $method,
            path: $path,
            query: $_GET,
            headers: $headers,
            cookies: $_COOKIE,
            rawBody: $rawBody,
        );
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        if ($this->parsedBody !== null) {
            return $this->parsedBody;
        }

        $trimmed = trim($this->rawBody);
        if ($trimmed === '') {
            $this->parsedBody = [];
            return $this->parsedBody;
        }

        $decoded = json_decode($trimmed, true);
        if (!is_array($decoded)) {
            throw HttpException::badRequest('Invalid JSON request body.', 'INVALID_JSON');
        }

        $this->parsedBody = $decoded;
        return $this->parsedBody;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function cookie(string $name, ?string $default = null): ?string
    {
        $val = $this->cookies[$name] ?? null;
        return ($val !== null && $val !== '') ? $val : $default;
    }

    public function queryString(string $key, ?string $default = null): ?string
    {
        $val = $this->query[$key] ?? null;
        if ($val === null || is_array($val)) {
            return $default;
        }
        $trimmed = trim((string) $val);
        return $trimmed === '' ? $default : $trimmed;
    }

    public function queryInt(string $key, int $default): int
    {
        $val = $this->queryString($key);
        if ($val === null || !is_numeric($val)) {
            return $default;
        }
        return (int) $val;
    }

    public function queryBool(string $key, bool $default = false): bool
    {
        $val = $this->queryString($key);
        if ($val === null) {
            return $default;
        }
        return in_array(strtolower($val), ['1', 'true', 'yes', 'on'], true);
    }

    /** @return list<string> */
    public function queryList(string $key): array
    {
        $val = $this->query[$key] ?? null;
        if ($val === null) {
            return [];
        }
        $items = is_array($val) ? $val : explode(',', (string) $val);
        $clean = [];
        foreach ($items as $item) {
            $t = trim((string) $item);
            if ($t !== '') {
                $clean[] = $t;
            }
        }
        return array_values(array_unique($clean));
    }

    public function param(string $key, string $default = ''): string
    {
        return $this->params[$key] ?? $default;
    }

    public function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    public function userAgent(): string
    {
        return substr($this->header('user-agent', 'unknown') ?? 'unknown', 0, 255);
    }
}
