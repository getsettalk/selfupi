<?php

declare(strict_types=1);

namespace SelfUpi\Core;

final class Response
{
    /** @var array<string, string> */
    private array $headers = [];

    private bool $framable = false;

    private function __construct(
        private string $body = '',
        private int $status = 200
    ) {
    }

    public static function make(string $body = '', int $status = 200): self
    {
        return new self($body, $status);
    }

    public static function html(string $html, int $status = 200): self
    {
        return (new self($html, $status))->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    public static function text(string $text, int $status = 200): self
    {
        return (new self($text, $status))->withHeader('Content-Type', 'text/plain; charset=utf-8');
    }

    /** @param array<string, mixed>|list<mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return (new self($body === false ? '{}' : $body, $status))
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    /** @param array<string, mixed> $extra */
    public static function apiError(string $code, string $message, int $status, array $extra = []): self
    {
        return self::json(array_merge([
            'ok' => false,
            'error' => $code,
            'message' => $message,
        ], $extra), $status);
    }

    public static function redirect(string $to, int $status = 302): self
    {
        return (new self('', $status))->withHeader('Location', $to);
    }

    public static function noContent(): self
    {
        return new self('', 204);
    }

    public static function file(string $contents, string $contentType, ?string $downloadAs = null, int $maxAge = 0): self
    {
        $response = (new self($contents, 200))->withHeader('Content-Type', $contentType);

        if ($downloadAs !== null) {
            $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $downloadAs) ?? 'download';
            $response = $response->withHeader('Content-Disposition', 'attachment; filename="' . $safe . '"');
        }

        if ($maxAge > 0) {
            $response = $response->withHeader('Cache-Control', 'public, max-age=' . $maxAge);
        }

        return $response;
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    /**
     * Marks a response as safe to embed in any site's iframe.
     *
     * Used only by the hosted checkout, which exists to be framed by merchants.
     * `X-Frame-Options` has no valid "allow everyone" value, so the header is
     * omitted entirely and CSP frame-ancestors carries the intent.
     */
    public function framableAnywhere(): self
    {
        $this->framable = true;

        return $this;
    }

    public function withStatus(int $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);

            foreach ($this->securityHeaders() as $name => $value) {
                header($name . ': ' . $value);
            }

            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        echo $this->body;
    }

    /** @return array<string, string> */
    private function securityHeaders(): array
    {
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Permissions-Policy' => 'geolocation=(), microphone=(), camera=(), payment=(self)',
        ];

        if (Config::bool('app.force_https')) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        if ($this->framable) {
            unset($headers['X-Frame-Options'], $headers['Cross-Origin-Opener-Policy']);
            $headers['Content-Security-Policy'] = 'frame-ancestors *';
        } elseif (isset($this->headers['X-Frame-Options'])) {
            unset($headers['X-Frame-Options']);
        }

        return $headers;
    }
}
