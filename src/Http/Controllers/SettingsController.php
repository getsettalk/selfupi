<?php

declare(strict_types=1);

namespace SelfUpi\Http\Controllers;

use SelfUpi\Core\Config;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Core\Session;
use SelfUpi\Core\Validator;
use SelfUpi\Services\WebhookService;
use SelfUpi\Models\AuditLog;
use SelfUpi\Models\Merchant;
use SelfUpi\Support\Money;
use SelfUpi\Verifiers\VerifierRegistry;

final class SettingsController extends Controller
{
    private const MAX_LOGO_BYTES = 2 * 1024 * 1024;

    public function index(Request $request): Response
    {
        $merchant = $this->requireMerchant();

        return $this->view('dashboard.settings', [
            'title' => 'Settings',
            'merchant' => $merchant,
            'verifiers' => VerifierRegistry::all(),
            'hasPaytmKey' => Merchant::paytmKey($merchant) !== null,
            'minAmount' => Money::toRupees((int) $merchant['min_amount_paise']),
            'maxAmount' => Money::toRupees((int) $merchant['max_amount_paise']),
        ]);
    }

    public function save(Request $request): Response
    {
        $user = $this->requireUser();
        $merchant = $this->requireMerchant();

        $validator = Validator::make($request->all(), [
            'business_name' => 'required|trim|string|minlen:2|maxlen:80|no_control',
            'payee_name' => 'required|trim|string|minlen:2|maxlen:50|no_control',
            'upi_id' => 'required|trim|upi_id',
            'verifier' => 'required|in:' . implode(',', VerifierRegistry::keys()),
            'webhook_url' => 'nullable|trim|' . WebhookService::urlRule() . '|maxlen:400',
            'order_ttl_seconds' => 'nullable|int|between:60,3600',
            'min_amount' => 'nullable|amount',
            'max_amount' => 'nullable|amount',
            'manual_auto_approve' => 'nullable|bool',
            'paytm_mid' => 'nullable|trim|string|maxlen:60|regex:/^[A-Za-z0-9_-]+$/',
            'paytm_key' => 'nullable|trim|string|maxlen:120|no_control',
            'paytm_status_url' => 'nullable|trim|https_url|maxlen:300',
        ], [
            'upi_id.required' => 'A UPI ID is needed before you can take payments.',
        ]);

        if ($validator->fails()) {
            Session::flashErrors($validator->firstErrors(), $request->all());

            return $this->redirect('/settings');
        }

        $data = $validator->validated();

        $min = isset($data['min_amount']) ? (int) $data['min_amount'] : (int) $merchant['min_amount_paise'];
        $max = isset($data['max_amount']) ? (int) $data['max_amount'] : (int) $merchant['max_amount_paise'];

        if ($min < 100) {
            $min = 100;
        }

        if ($max <= $min) {
            Session::flashErrors(['max_amount' => 'Maximum must be more than the minimum.'], $request->all());

            return $this->redirect('/settings');
        }

        $update = [
            'business_name' => (string) $data['business_name'],
            'payee_name' => (string) $data['payee_name'],
            'upi_id' => (string) $data['upi_id'],
            'verifier' => (string) $data['verifier'],
            'webhook_url' => $data['webhook_url'] ?? null,
            'order_ttl_seconds' => (int) ($data['order_ttl_seconds'] ?? $merchant['order_ttl_seconds']),
            'min_amount_paise' => $min,
            'max_amount_paise' => $max,
            'manual_auto_approve' => !empty($data['manual_auto_approve']) ? 1 : 0,
            'paytm_mid' => $data['paytm_mid'] ?? null,
            'paytm_status_url' => $data['paytm_status_url'] ?? null,
        ];

        $logo = $this->storeLogo($request);

        if ($logo !== null) {
            $update['logo_path'] = $logo;
        }

        Merchant::update((int) $merchant['id'], $update);

        // The key is only replaced when a new one is actually typed in.
        if (!empty($data['paytm_key'])) {
            Merchant::setPaytmKey((int) $merchant['id'], (string) $data['paytm_key']);
        }

        AuditLog::record(
            'merchant.settings_updated',
            (int) $user['id'],
            (int) $merchant['id'],
            'merchant',
            (string) $merchant['id'],
            ['verifier' => $update['verifier']],
            $request->ip
        );

        Session::flash('success', 'Settings saved.');

        return $this->redirect('/settings');
    }

    private function storeLogo(Request $request): ?string
    {
        $file = $_FILES['logo'] ?? null;

        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            Session::flash('error', 'The logo could not be uploaded.');

            return null;
        }

        if (($file['size'] ?? 0) > self::MAX_LOGO_BYTES) {
            Session::flash('error', 'Logo must be under 2 MB.');

            return null;
        }

        $tmp = (string) $file['tmp_name'];
        $info = @getimagesize($tmp);

        if ($info === false) {
            Session::flash('error', 'That file is not an image.');

            return null;
        }

        $allowed = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
        $type = $info[2] ?? 0;

        if (!isset($allowed[$type])) {
            Session::flash('error', 'Use a PNG, JPG or WebP image.');

            return null;
        }

        $directory = Config::string('app.upload_path');

        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $name = 'logo_' . bin2hex(random_bytes(8)) . '.' . $allowed[$type];
        $destination = rtrim($directory, '/') . '/' . $name;

        $moved = is_uploaded_file($tmp)
            ? move_uploaded_file($tmp, $destination)
            : rename($tmp, $destination);

        if (!$moved) {
            Session::flash('error', 'The logo could not be saved.');

            return null;
        }

        @chmod($destination, 0644);

        return $name;
    }
}
