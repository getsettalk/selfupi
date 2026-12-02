<?php

declare(strict_types=1);

namespace SelfUpi\Core;

/**
 * Small outbound HTTP client (cURL with a stream fallback).
 *
 * Every outbound call from SelfUPI — webhooks and provider status checks —
 * goes through here so timeouts, redirects and SSRF guards are consistent.
 */
final class Http
{
    /**
     * @param array<string, string> $headers
     * @return array{status:int, body:string, error:?string, duration_ms:int}
     */
    public static function request(
        string $method,
        string $url,
        ?string $body = null,
        array $headers = [],
        int $timeoutSeconds = 15,
        bool $blockPrivateHosts = true
    ): array {
        $start = microtime(true);

        if ($blockPrivateHosts && !self::isPublicUrl($url)) {
            return [
                'status' => 0,
                'body' => '',
                'error' => 'blocked_host',
                'duration_ms' => 0,
            ];
        }

        if (function_exists('curl_init')) {
            $result = self::viaCurl($method, $url, $body, $headers, $timeoutSeconds);
        } else {
            $result = self::viaStream($method, $url, $body, $headers, $timeoutSeconds);
        }

        $result['duration_ms'] = (int) round((microtime(true) - $start) * 1000);

        return $result;
    }

    /**
     * @param array<string, string> $headers
     * @return array{status:int, body:string, error:?string, duration_ms:int}
     */
    private static function viaCurl(string $method, string $url, ?string $body, array $headers, int $timeout): array
    {
        $handle = curl_init();
        $headerLines = [];

        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        curl_setopt_array($handle, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_USERAGENT => 'SelfUPI/1.0 (+https://github.com/selfupi/selfupi)',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ]);

        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = $response === false ? (curl_error($handle) ?: 'request_failed') : null;
        curl_close($handle);

        return [
            'status' => $status,
            'body' => is_string($response) ? substr($response, 0, 65536) : '',
            'error' => $error,
            'duration_ms' => 0,
        ];
    }

    /**
     * @param array<string, string> $headers
     * @return array{status:int, body:string, error:?string, duration_ms:int}
     */
    private static function viaStream(string $method, string $url, ?string $body, array $headers, int $timeout): array
    {
        $headerString = '';

        foreach ($headers as $name => $value) {
            $headerString .= $name . ': ' . $value . "\r\n";
        }

        $context = stream_context_create([
            'http' => [
                'method' => strtoupper($method),
                'header' => $headerString,
                'content' => $body ?? '',
                'timeout' => $timeout,
                'ignore_errors' => true,
                'follow_location' => 0,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);
        $status = 0;

        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $matches) === 1) {
                $status = (int) $matches[1];
            }
        }

        return [
            'status' => $status,
            'body' => is_string($response) ? substr($response, 0, 65536) : '',
            'error' => $response === false ? 'request_failed' : null,
            'duration_ms' => 0,
        ];
    }

    /**
     * Rejects loopback, link-local and RFC1918 destinations so a merchant cannot
     * point a webhook at the host's own internal services.
     *
     * Shared hosts sometimes disable the DNS functions. When that happens the
     * address check is impossible, so the hostname itself is screened instead
     * and the gap is logged rather than silently failing every webhook.
     */
    public static function isPublicUrl(string $url): bool
    {
        if (Config::bool('app.allow_private_webhooks')) {
            return true;
        }

        $parts = parse_url($url);

        if ($parts === false || !isset($parts['host'], $parts['scheme'])) {
            return false;
        }

        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return false;
        }

        $host = $parts['host'];

        if (self::isPrivateHostname($host)) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::isPublicAddress($host);
        }

        $addresses = self::resolve($host);

        if ($addresses === null) {
            // DNS lookups are unavailable on this host. The name passed the
            // literal screen above, so allow it and say so once.
            Logger::warning('DNS functions unavailable; webhook host could not be resolved for checking', [
                'host' => $host,
            ]);

            return true;
        }

        if ($addresses === []) {
            return false;
        }

        foreach ($addresses as $address) {
            if (!self::isPublicAddress($address)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, string>|null null when the host cannot do DNS at all
     */
    private static function resolve(string $host): ?array
    {
        $canLookup = function_exists('dns_get_record') || function_exists('gethostbyname');

        if (!$canLookup) {
            return null;
        }

        $addresses = [];

        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

            foreach ($records as $record) {
                if (isset($record['ip'])) {
                    $addresses[] = (string) $record['ip'];
                }

                if (isset($record['ipv6'])) {
                    $addresses[] = (string) $record['ipv6'];
                }
            }
        }

        if ($addresses === [] && function_exists('gethostbyname')) {
            $resolved = @gethostbyname($host);

            if (is_string($resolved) && $resolved !== $host && filter_var($resolved, FILTER_VALIDATE_IP) !== false) {
                $addresses[] = $resolved;
            }
        }

        return $addresses;
    }

    private static function isPublicAddress(string $address): bool
    {
        return filter_var(
            $address,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    /** Catches the obvious internal names without needing a resolver. */
    public static function isPrivateHostname(string $host): bool
    {
        $host = strtolower(rtrim($host, '.'));

        if ($host === '' || $host === 'localhost') {
            return true;
        }

        foreach (['.localhost', '.local', '.internal', '.lan', '.home.arpa', '.test', '.localdomain'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        // A bare label with no dot can only be an internal name.
        return !str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_IP) === false;
    }
}
