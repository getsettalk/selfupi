<?php

declare(strict_types=1);

use SelfUpi\Core\Env;

$root = dirname(__DIR__);

/** Reads an env value, falling back to $default when it is missing OR blank. */
$env = static function (string $key, ?string $default = null) : ?string {
    $value = Env::get($key);

    return $value === null || $value === '' ? $default : $value;
};

return [
    'app' => [
        'name' => $env('APP_NAME', 'SelfUPI'),
        'url' => rtrim((string) $env('APP_URL', 'http://localhost:8000'), '/'),
        'env' => $env('APP_ENV', 'production'),
        'debug' => Env::bool('APP_DEBUG', false),
        'key' => (string) Env::get('APP_KEY', ''),
        'force_https' => Env::bool('FORCE_HTTPS', false),
        'trusted_proxies' => (string) Env::get('TRUSTED_PROXIES', ''),
        'allow_private_webhooks' => Env::bool('ALLOW_PRIVATE_WEBHOOKS', false),
        'log_path' => $root . '/storage/logs',
        'upload_path' => $root . '/storage/uploads',
        'timezone' => $env('APP_TIMEZONE', 'Asia/Kolkata'),
        'support_email' => Env::get('SUPPORT_EMAIL', ''),
    ],

    'db' => [
        'driver' => $env('DB_DRIVER', 'sqlite'),
        'sqlite_path' => (string) $env('DB_SQLITE_PATH', $root . '/storage/db/selfupi.sqlite'),
        'host' => $env('DB_HOST', '127.0.0.1'),
        'port' => Env::int('DB_PORT', 3306),
        'database' => $env('DB_DATABASE', 'selfupi'),
        'username' => $env('DB_USERNAME', 'root'),
        'password' => $env('DB_PASSWORD', ''),
        'charset' => 'utf8mb4',
    ],

    'session' => [
        'name' => $env('SESSION_NAME', 'selfupi_session'),
        'lifetime' => Env::int('SESSION_LIFETIME', 0),
        'path' => $root . '/storage/cache',
    ],

    'checkout' => [
        'poll_interval_ms' => Env::int('CHECKOUT_POLL_INTERVAL_MS', 3000),
        'default_ttl_seconds' => Env::int('ORDER_TTL_SECONDS', 300),
    ],

    'qr' => [
        'module_size' => Env::int('QR_MODULE_SIZE', 6),
        'ecc_level' => $env('QR_ECC_LEVEL', 'M'),
    ],

    'webhooks' => [
        'timeout' => Env::int('WEBHOOK_TIMEOUT', 15),
        'tolerance' => Env::int('WEBHOOK_TOLERANCE', 300),
    ],

    'paytm' => [
        'staging' => Env::bool('PAYTM_STAGING', false),
    ],

    'limits' => [
        'api_per_minute' => Env::int('RATE_API_PER_MINUTE', 60),
        'login_per_15min' => Env::int('RATE_LOGIN_PER_15MIN', 10),
        'reference_per_hour' => Env::int('RATE_REFERENCE_PER_HOUR', 15),
        'signup_per_hour' => Env::int('RATE_SIGNUP_PER_HOUR', 5),
    ],

    'mail' => [
        'driver' => $env('MAIL_DRIVER', 'log'),
        'from_address' => $env('MAIL_FROM_ADDRESS', 'no-reply@localhost'),
        'from_name' => $env('MAIL_FROM_NAME', 'SelfUPI'),
        'smtp_host' => Env::get('SMTP_HOST', ''),
        'smtp_port' => Env::int('SMTP_PORT', 587),
        'smtp_user' => Env::get('SMTP_USER', ''),
        'smtp_pass' => Env::get('SMTP_PASS', ''),
        'smtp_secure' => $env('SMTP_SECURE', 'tls'),
    ],
];
