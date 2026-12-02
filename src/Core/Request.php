<?php

declare(strict_types=1);

namespace SelfUpi\Core;

final class Request
{
    /** @var array<string, mixed> */
    private array $json = [];

    private bool $jsonParsed = false;

    private function __construct(
        public readonly string $method,
        public readonly string $path,
        /** @var array<string, mixed> */
        public readonly array $query,
        /** @var array<string, mixed> */
        public readonly array $post,
        /** @var array<string, string> */
        public readonly array $headers,
        /** @var array<string, mixed> */
        public readonly array $files,
        public readonly string $body,
        public readonly string $ip,
        public readonly string $userAgent
    ) {
    }

    public static function capture(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        $path = '/' . trim(rawurldecode($path), '/');

        $body = (string) file_get_contents('php://input');

        return new self(
            $method,
            $path === '//' ? '/' : $path,
            $_GET,
            $_POST,
            self::collectHeaders(),
            $_FILES,
            $body,
            self::clientIp(),
            substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500)
        );
    }

    /**
     * Test/CLI factory.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, string> $headers
     */
    public static function create(
        string $method,
        string $path,
        array $query = [],
        array $post = [],
        array $headers = [],
        string $body = '',
        string $ip = '127.0.0.1'
    ): self {
        $normalised = [];
        foreach ($headers as $name => $value) {
            $normalised[strtolower($name)] = $value;
        }

        return new self(strtoupper($method), $path, $query, $post, $normalised, [], $body, $ip, 'test');
    }

    /** @return array<string, string> */
    private static function collectHeaders(): array
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with((string) $key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr((string) $key, 5)));
                $headers[$name] = (string) $value;
            }
        }

        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        if (isset($_SERVER['CONTENT_LENGTH'])) {
            $headers['content-length'] = (string) $_SERVER['CONTENT_LENGTH'];
        }

        return $headers;
    }

    /**
     * Only trusts proxy headers when TRUSTED_PROXIES is configured, so a
     * default install cannot be spoofed through X-Forwarded-For.
     */
    private static function clientIp(): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $trusted = array_filter(array_map('trim', explode(',', Config::string('app.trusted_proxies'))));

        if ($trusted === [] || !in_array($remote, $trusted, true)) {
            return $remote;
        }

        $forwarded = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');

        foreach (explode(',', $forwarded) as $candidate) {
            $candidate = trim($candidate);

            if (filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                return $candidate;
            }
        }

        return $remote;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function isJson(): bool
    {
        return str_contains(strtolower((string) $this->header('content-type', '')), 'application/json');
    }

    public function wantsJson(): bool
    {
        return $this->isJson()
            || str_contains(strtolower((string) $this->header('accept', '')), 'application/json')
            || str_starts_with($this->path, '/api/');
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        if ($this->jsonParsed) {
            return $this->json;
        }

        $this->jsonParsed = true;

        if ($this->body === '') {
            return $this->json = [];
        }

        $decoded = json_decode($this->body, true);

        return $this->json = is_array($decoded) ? $decoded : [];
    }

    public function jsonIsValid(): bool
    {
        if ($this->body === '') {
            return false;
        }

        json_decode($this->body, true);

        return json_last_error() === JSON_ERROR_NONE;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if ($this->isJson()) {
            $json = $this->json();

            if (array_key_exists($key, $json)) {
                return $json[$key];
            }
        }

        return $this->post[$key] ?? $this->query[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_merge($this->query, $this->post, $this->isJson() ? $this->json() : []);
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function bearerToken(): ?string
    {
        $header = (string) $this->header('authorization', '');

        if (stripos($header, 'bearer ') === 0) {
            return substr($header, 7);
        }

        return null;
    }

    public function isSecure(): bool
    {
        if (($_SERVER['HTTPS'] ?? '') !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }

        return strtolower((string) $this->header('x-forwarded-proto', '')) === 'https';
    }
}
