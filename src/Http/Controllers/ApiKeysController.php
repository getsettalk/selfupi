<?php

declare(strict_types=1);

namespace SelfUpi\Http\Controllers;

use SelfUpi\Core\Config;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Core\Session;
use SelfUpi\Models\ApiKey;
use SelfUpi\Models\AuditLog;

final class ApiKeysController extends Controller
{
    public function index(Request $request): Response
    {
        $merchant = $this->requireMerchant();
        $key = ApiKey::activeForMerchant((int) $merchant['id']);

        // Shown exactly once, right after creation.
        $freshKey = Session::get('_fresh_api_key');
        Session::forget('_fresh_api_key');

        $freshSecret = Session::get('_fresh_webhook_secret');
        Session::forget('_fresh_webhook_secret');

        return $this->view('dashboard.api_keys', [
            'title' => 'API & webhooks',
            'merchant' => $merchant,
            'apiKey' => $key,
            'webhookSecret' => $key === null ? null : ApiKey::webhookSecret($key),
            'freshKey' => is_string($freshKey) ? $freshKey : null,
            'freshSecret' => is_string($freshSecret) ? $freshSecret : null,
            'baseUrl' => rtrim(Config::string('app.url'), '/') . '/api/v1',
            'checkoutScript' => rtrim(Config::string('app.url'), '/') . '/checkout.js',
        ]);
    }

    public function regenerate(Request $request): Response
    {
        $user = $this->requireUser();
        $merchant = $this->requireMerchant();

        ApiKey::revokeAllForMerchant((int) $merchant['id']);
        $issued = ApiKey::issue((int) $merchant['id'], 'Default key');

        Session::put('_fresh_api_key', $issued['key']);
        Session::put('_fresh_webhook_secret', $issued['webhook_secret']);

        AuditLog::record('api_key.regenerated', (int) $user['id'], (int) $merchant['id'], 'api_key', (string) $issued['id'], [], $request->ip);
        Session::flash('success', 'New API key created. The old key stopped working immediately.');

        return $this->redirect('/api-keys');
    }

    public function rotateSecret(Request $request): Response
    {
        $user = $this->requireUser();
        $merchant = $this->requireMerchant();

        $key = ApiKey::activeForMerchant((int) $merchant['id']);

        if ($key === null) {
            Session::flash('error', 'Create an API key first.');

            return $this->redirect('/api-keys');
        }

        $secret = ApiKey::rotateSecret((int) $key['id']);
        Session::put('_fresh_webhook_secret', $secret);

        AuditLog::record('webhook_secret.rotated', (int) $user['id'], (int) $merchant['id'], 'api_key', (string) $key['id'], [], $request->ip);
        Session::flash('success', 'Webhook secret replaced. Update it on your server now.');

        return $this->redirect('/api-keys');
    }
}
