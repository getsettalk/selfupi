<?php

declare(strict_types=1);

namespace SelfUpi\Http\Controllers;

use SelfUpi\Core\App;
use SelfUpi\Core\Auth;
use SelfUpi\Core\Config;
use SelfUpi\Core\Crypto;
use SelfUpi\Core\Db;
use SelfUpi\Core\HttpException;
use SelfUpi\Core\Migrator;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Core\Validator;
use SelfUpi\Core\View;
use SelfUpi\Models\ApiKey;
use SelfUpi\Models\Merchant;
use SelfUpi\Models\User;

/**
 * One-time web installer for hosts without shell access.
 *
 * It is reachable ONLY while the install is unfinished: as soon as APP_KEY is
 * written and a user exists, every route here answers 404. That is the same
 * window the CLI installer runs in.
 */
final class InstallController extends Controller
{
    public function show(Request $request): Response
    {
        $this->guard();

        return Response::html(View::page('install.form', [
            'title' => 'Install SelfUPI',
            'checks' => $this->environmentChecks(),
            'canProceed' => $this->environmentChecks()['blocking'] === [],
            'suggestedUrl' => $this->guessUrl($request),
            'errors' => [],
            'old' => [],
            'flash' => [],
            'authUser' => null,
        ], 'layouts.auth'));
    }

    public function run(Request $request): Response
    {
        $this->guard();

        $checks = $this->environmentChecks();

        if ($checks['blocking'] !== []) {
            throw new HttpException(400, 'Fix the listed problems first.', 'environment');
        }

        $validator = Validator::make($request->all(), [
            'app_url' => 'required|trim|url|maxlen:200',
            'db_driver' => 'required|in:sqlite,mysql',
            'db_host' => 'nullable|trim|string|maxlen:120',
            'db_port' => 'nullable|int|between:1,65535',
            'db_database' => 'nullable|trim|string|maxlen:64|regex:/^[A-Za-z0-9_-]+$/',
            'db_username' => 'nullable|trim|string|maxlen:64',
            'db_password' => 'nullable|string|maxlen:200',
            'name' => 'required|trim|string|minlen:2|maxlen:80|no_control',
            'business_name' => 'required|trim|string|minlen:2|maxlen:80|no_control',
            'email' => 'required|trim|lower|email',
            'password' => 'required|string|minlen:10|maxlen:200|confirmed',
        ], [
            'password.minlen' => 'Use at least 10 characters.',
            'password.confirmed' => 'The two passwords do not match.',
        ]);

        if ($validator->fails()) {
            return Response::html(View::page('install.form', [
                'title' => 'Install SelfUPI',
                'checks' => $checks,
                'canProceed' => true,
                'suggestedUrl' => (string) $request->input('app_url', ''),
                'errors' => $validator->firstErrors(),
                'old' => $request->all(),
                'flash' => [],
                'authUser' => null,
            ], 'layouts.auth'), 422);
        }

        $data = $validator->validated();

        $env = [
            'APP_URL' => rtrim((string) $data['app_url'], '/'),
            'APP_KEY' => Crypto::generateKey(),
            'APP_DEBUG' => 'false',
            'DB_DRIVER' => (string) $data['db_driver'],
        ];

        if ($data['db_driver'] === 'mysql') {
            $env['DB_HOST'] = (string) ($data['db_host'] ?? '127.0.0.1');
            $env['DB_PORT'] = (string) ($data['db_port'] ?? 3306);
            $env['DB_DATABASE'] = (string) ($data['db_database'] ?? 'selfupi');
            $env['DB_USERNAME'] = (string) ($data['db_username'] ?? '');
            $env['DB_PASSWORD'] = (string) ($data['db_password'] ?? '');
        }

        $this->writeEnv($env);

        // Reload configuration with the values we just wrote.
        $config = require App::root() . '/config/config.php';
        Config::set($config);
        Db::disconnect();

        try {
            (new Migrator(App::root() . '/database/migrations'))->run();
        } catch (\Throwable $e) {
            throw new HttpException(400, 'Database setup failed: ' . $e->getMessage(), 'database');
        }

        if (User::count() > 0) {
            return Response::redirect('/login');
        }

        Db::transaction(static function () use ($data): void {
            $userId = User::create(
                (string) $data['email'],
                Auth::hash((string) $data['password']),
                (string) $data['name'],
                'admin'
            );

            $merchantId = Merchant::create($userId, (string) $data['business_name']);
            ApiKey::issue($merchantId, 'Default key');
        });

        return Response::html(View::page('install.done', [
            'title' => 'SelfUPI is installed',
            'email' => (string) $data['email'],
            'errors' => [],
            'old' => [],
            'flash' => [],
            'authUser' => null,
        ], 'layouts.auth'));
    }

    /** Closes the installer the moment the install is complete. */
    private function guard(): void
    {
        if (Config::string('app.key') === '') {
            return;
        }

        try {
            if (User::count() === 0) {
                return;
            }
        } catch (\Throwable) {
            return; // tables not created yet
        }

        throw new HttpException(404, 'Page not found.', 'not_found');
    }

    /** @return array{items: array<int, array{label:string, ok:bool, detail:string}>, blocking: array<int, string>} */
    private function environmentChecks(): array
    {
        $root = App::root();
        $items = [];
        $blocking = [];

        $phpOk = version_compare(PHP_VERSION, '8.1.0', '>=');
        $items[] = ['label' => 'PHP 8.1 or newer', 'ok' => $phpOk, 'detail' => PHP_VERSION];

        if (!$phpOk) {
            $blocking[] = 'PHP ' . PHP_VERSION . ' is too old.';
        }

        foreach (['pdo', 'openssl', 'mbstring', 'json'] as $extension) {
            $loaded = extension_loaded($extension);
            $items[] = ['label' => 'ext-' . $extension, 'ok' => $loaded, 'detail' => $loaded ? 'loaded' : 'missing'];

            if (!$loaded) {
                $blocking[] = 'The ' . $extension . ' extension is required.';
            }
        }

        foreach (['gd' => 'PNG QR codes', 'curl' => 'faster webhooks'] as $extension => $why) {
            $loaded = extension_loaded($extension);
            $items[] = ['label' => 'ext-' . $extension . ' (optional)', 'ok' => $loaded, 'detail' => $loaded ? 'loaded' : 'missing — ' . $why];
        }

        $envWritable = is_writable($root . '/.env') || is_writable($root);
        $items[] = ['label' => 'Can write .env', 'ok' => $envWritable, 'detail' => $envWritable ? 'yes' : 'make the project folder writable'];

        if (!$envWritable) {
            $blocking[] = 'The project folder (or .env) must be writable.';
        }

        $storageWritable = is_writable($root . '/storage');
        $items[] = ['label' => 'storage/ writable', 'ok' => $storageWritable, 'detail' => $storageWritable ? 'yes' : 'chmod -R 775 storage'];

        if (!$storageWritable) {
            $blocking[] = 'storage/ must be writable.';
        }

        return ['items' => $items, 'blocking' => $blocking];
    }

    private function guessUrl(Request $request): string
    {
        $scheme = $request->isSecure() ? 'https' : 'http';
        $host = (string) $request->header('host', 'localhost');

        return $scheme . '://' . $host;
    }

    /** @param array<string, string> $values */
    private function writeEnv(array $values): void
    {
        $root = App::root();
        $path = $root . '/.env';

        if (!is_file($path)) {
            copy($root . '/.env.example', $path);
        }

        $contents = (string) file_get_contents($path);

        foreach ($values as $key => $value) {
            $line = $key . '=' . (preg_match('/^[A-Za-z0-9_.\/:-]*$/', $value) === 1
                ? $value
                : '"' . addcslashes($value, '"\\') . '"');

            $contents = preg_match('/^' . preg_quote($key, '/') . '=.*$/m', $contents) === 1
                ? (string) preg_replace('/^' . preg_quote($key, '/') . '=.*$/m', $line, $contents)
                : rtrim($contents) . PHP_EOL . $line . PHP_EOL;
        }

        file_put_contents($path, $contents);
        @chmod($path, 0600);
    }
}
