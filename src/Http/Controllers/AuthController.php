<?php

declare(strict_types=1);

namespace SelfUpi\Http\Controllers;

use SelfUpi\Core\Auth;
use SelfUpi\Core\Config;
use SelfUpi\Core\Db;
use SelfUpi\Core\HttpException;
use SelfUpi\Core\RateLimiter;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Core\Session;
use SelfUpi\Core\Str;
use SelfUpi\Core\Validator;
use SelfUpi\Mail\Mailer;
use SelfUpi\Models\ApiKey;
use SelfUpi\Models\AuditLog;
use SelfUpi\Models\Merchant;
use SelfUpi\Models\Setting;
use SelfUpi\Models\User;

final class AuthController extends Controller
{
    public function showLogin(Request $request): Response
    {
        if (Auth::check()) {
            return $this->redirect('/dashboard');
        }

        return $this->view('auth.login', ['title' => 'Sign in'], 'layouts.auth');
    }

    public function login(Request $request): Response
    {
        $limitKey = 'login:' . $request->ip;

        if (!RateLimiter::hit($limitKey, Config::int('limits.login_per_15min', 10), 900)) {
            Session::flash('error', 'Too many sign-in attempts. Try again in a few minutes.');

            return $this->redirect('/login');
        }

        $validator = Validator::make($request->all(), [
            'email' => 'required|trim|lower|email',
            'password' => 'required|string|minlen:1|maxlen:200',
        ]);

        if ($validator->fails()) {
            Session::flashErrors($validator->firstErrors(), ['email' => $request->input('email')]);

            return $this->redirect('/login');
        }

        $data = $validator->validated();
        $user = User::findByEmail((string) $data['email']);

        // Always run a verify so the response time does not reveal valid emails.
        $hash = $user['password_hash'] ?? '$2y$12$invalidinvalidinvalidinvalidinvalidinvalidinvalidinvalidinv';
        $ok = Auth::verify((string) $data['password'], (string) $hash);

        if (!$ok || $user === null || $user['status'] !== 'active') {
            AuditLog::record('auth.login_failed', null, null, 'user', (string) $data['email'], [], $request->ip, $request->userAgent);
            Session::flashErrors(['email' => 'Email or password is incorrect.'], ['email' => $data['email']]);

            return $this->redirect('/login');
        }

        if (Auth::needsRehash((string) $user['password_hash'])) {
            User::update((int) $user['id'], ['password_hash' => Auth::hash((string) $data['password'])]);
        }

        Auth::login((int) $user['id']);
        User::touchLogin((int) $user['id']);
        RateLimiter::clear($limitKey);

        AuditLog::record('auth.login', (int) $user['id'], null, 'user', (string) $user['id'], [], $request->ip, $request->userAgent);

        return $this->redirect($user['role'] === 'admin' ? '/admin' : '/dashboard');
    }

    public function showSignup(Request $request): Response
    {
        if (Auth::check()) {
            return $this->redirect('/dashboard');
        }

        if (!Setting::bool('signups_open', true)) {
            return $this->view('auth.closed', ['title' => 'Sign-ups are closed'], 'layouts.auth');
        }

        return $this->view('auth.signup', ['title' => 'Create your account'], 'layouts.auth');
    }

    public function signup(Request $request): Response
    {
        if (!Setting::bool('signups_open', true)) {
            throw new HttpException(403, 'Sign-ups are closed on this server.', 'signups_closed');
        }

        if (!RateLimiter::hit('signup:' . $request->ip, Config::int('limits.signup_per_hour', 5), 3600)) {
            Session::flash('error', 'Too many sign-ups from this address. Please try later.');

            return $this->redirect('/signup');
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|trim|string|minlen:2|maxlen:80|no_control',
            'business_name' => 'required|trim|string|minlen:2|maxlen:80|no_control',
            'email' => 'required|trim|lower|email',
            'password' => 'required|string|minlen:10|maxlen:200|confirmed',
        ], [
            'password.minlen' => 'Use at least 10 characters.',
            'password.confirmed' => 'The two passwords do not match.',
        ]);

        if ($validator->fails()) {
            Session::flashErrors($validator->firstErrors(), [
                'name' => $request->input('name'),
                'business_name' => $request->input('business_name'),
                'email' => $request->input('email'),
            ]);

            return $this->redirect('/signup');
        }

        $data = $validator->validated();

        if (User::emailExists((string) $data['email'])) {
            Session::flashErrors(['email' => 'An account with this email already exists.'], [
                'name' => $data['name'],
                'business_name' => $data['business_name'],
            ]);

            return $this->redirect('/signup');
        }

        $userId = Db::transaction(static function () use ($data): int {
            $isFirstUser = User::count() === 0;

            $userId = User::create(
                (string) $data['email'],
                Auth::hash((string) $data['password']),
                (string) $data['name'],
                $isFirstUser ? 'admin' : 'merchant'
            );

            $merchantId = Merchant::create($userId, (string) $data['business_name']);
            ApiKey::issue($merchantId, 'Default key');

            return $userId;
        });

        Auth::login($userId);
        AuditLog::record('auth.signup', $userId, null, 'user', (string) $userId, [], $request->ip, $request->userAgent);

        Session::flash('success', 'Welcome! Add your UPI ID in Settings to start accepting payments.');

        return $this->redirect('/settings');
    }

    public function logout(Request $request): Response
    {
        $user = Auth::user();

        if ($user !== null) {
            AuditLog::record('auth.logout', (int) $user['id'], null, null, null, [], $request->ip);
        }

        Auth::logout();

        return $this->redirect('/login');
    }

    public function showForgot(Request $request): Response
    {
        return $this->view('auth.forgot', ['title' => 'Reset your password'], 'layouts.auth');
    }

    public function sendReset(Request $request): Response
    {
        if (!RateLimiter::hit('reset:' . $request->ip, 5, 3600)) {
            Session::flash('error', 'Too many requests. Please try later.');

            return $this->redirect('/forgot-password');
        }

        $validator = Validator::make($request->all(), ['email' => 'required|trim|lower|email']);

        if ($validator->passes()) {
            $user = User::findByEmail((string) $validator->value('email'));

            if ($user !== null) {
                $token = Str::token(32);

                Db::insert('password_resets', [
                    'user_id' => (int) $user['id'],
                    'token_hash' => hash('sha256', $token),
                    'expires_at' => gmdate('Y-m-d H:i:s', time() + 3600),
                    'created_at' => Db::now(),
                ]);

                $link = rtrim(Config::string('app.url'), '/') . '/reset-password?token=' . $token;

                Mailer::send(
                    (string) $user['email'],
                    'Reset your ' . Config::string('app.name') . ' password',
                    "Someone asked to reset your password.\n\nOpen this link within one hour:\n{$link}\n\nIf it was not you, ignore this email."
                );
            }
        }

        // Identical answer whether or not the address exists.
        Session::flash('success', 'If that email has an account, a reset link is on its way.');

        return $this->redirect('/login');
    }

    public function showReset(Request $request): Response
    {
        return $this->view('auth.reset', [
            'title' => 'Choose a new password',
            'token' => (string) $request->query('token', ''),
        ], 'layouts.auth');
    }

    public function resetPassword(Request $request): Response
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required|trim|regex:/^[0-9a-f]{64}$/',
            'password' => 'required|string|minlen:10|maxlen:200|confirmed',
        ]);

        if ($validator->fails()) {
            Session::flashErrors($validator->firstErrors());

            return $this->redirect('/reset-password?token=' . urlencode((string) $request->input('token', '')));
        }

        $data = $validator->validated();

        $row = Db::selectOne(
            'SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > ? ORDER BY id DESC LIMIT 1',
            [hash('sha256', (string) $data['token']), Db::now()]
        );

        if ($row === null) {
            Session::flash('error', 'That reset link is no longer valid.');

            return $this->redirect('/forgot-password');
        }

        User::update((int) $row['user_id'], ['password_hash' => Auth::hash((string) $data['password'])]);
        Db::update('password_resets', ['used_at' => Db::now()], ['id' => (int) $row['id']]);

        AuditLog::record('auth.password_reset', (int) $row['user_id'], null, null, null, [], $request->ip);
        Session::flash('success', 'Password updated. Please sign in.');

        return $this->redirect('/login');
    }
}
