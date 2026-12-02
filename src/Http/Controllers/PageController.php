<?php

declare(strict_types=1);

namespace SelfUpi\Http\Controllers;

use SelfUpi\Core\Auth;
use SelfUpi\Core\Config;
use SelfUpi\Core\HttpException;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Models\Setting;
use SelfUpi\Verifiers\VerifierRegistry;

final class PageController extends Controller
{
    public function home(Request $request): Response
    {
        if (Auth::check()) {
            return $this->redirect(Auth::isAdmin() ? '/admin' : '/dashboard');
        }

        return $this->view('pages.home', [
            'title' => 'Self-hosted UPI payment gateway',
            'verifiers' => VerifierRegistry::all(),
            'signupsOpen' => Setting::bool('signups_open', true),
            'announcement' => Setting::get('announcement'),
        ], 'layouts.public');
    }

    public function docs(Request $request): Response
    {
        $base = rtrim(Config::string('app.url'), '/');

        return $this->view('pages.docs', [
            'title' => 'API documentation',
            'base' => $base,
            'apiBase' => $base . '/api/v1',
        ], 'layouts.public');
    }

    /** Serves a merchant logo from storage without exposing the directory. */
    public function logo(Request $request, string $name): Response
    {
        if (preg_match('/^logo_[0-9a-f]{16}\.(png|jpg|webp)$/', $name) !== 1) {
            throw new HttpException(404, 'Not found.', 'not_found');
        }

        $path = rtrim(Config::string('app.upload_path'), '/') . '/' . $name;

        if (!is_file($path)) {
            throw new HttpException(404, 'Not found.', 'not_found');
        }

        $types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return Response::file(
            (string) file_get_contents($path),
            $types[$extension] ?? 'application/octet-stream',
            null,
            86400
        );
    }

    /** Lightweight health endpoint for uptime monitors. */
    public function health(Request $request): Response
    {
        $ok = true;
        $checks = [];

        try {
            \SelfUpi\Core\Db::scalar('SELECT 1');
            $checks['database'] = 'ok';
        } catch (\Throwable $e) {
            $ok = false;
            $checks['database'] = 'error';
        }

        $checks['writable_storage'] = is_writable(\SelfUpi\Core\App::root() . '/storage') ? 'ok' : 'error';

        if ($checks['writable_storage'] !== 'ok') {
            $ok = false;
        }

        return Response::json([
            'ok' => $ok,
            'app' => Config::string('app.name'),
            'version' => '1.0.0',
            'time' => gmdate('c'),
            'checks' => $checks,
        ], $ok ? 200 : 503);
    }
}
