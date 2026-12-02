<?php

declare(strict_types=1);

namespace SelfUpi\Http\Controllers;

use SelfUpi\Core\Auth;
use SelfUpi\Core\HttpException;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Core\Session;
use SelfUpi\Core\Validator;
use SelfUpi\Core\View;

abstract class Controller
{
    /** @param array<string, mixed> $data */
    protected function view(string $template, array $data = [], string $layout = 'layouts.app'): Response
    {
        $data['flash'] = Session::takeFlash();
        $data['errors'] = $data['errors'] ?? Session::takeErrors();
        $data['old'] = $data['old'] ?? Session::takeOld();
        $data['authUser'] = Auth::user();

        return Response::html(View::page($template, $data, $layout));
    }

    protected function redirect(string $to): Response
    {
        return Response::redirect($to);
    }

    protected function back(Request $request, string $fallback = '/'): Response
    {
        $referer = (string) $request->header('referer', '');
        $appUrl = \SelfUpi\Core\Config::string('app.url');

        if ($referer !== '' && str_starts_with($referer, $appUrl)) {
            return Response::redirect($referer);
        }

        return Response::redirect($fallback);
    }

    /**
     * @param array<string, string> $rules
     * @param array<string, string> $messages
     * @return array<string, mixed>
     */
    protected function validate(Request $request, array $rules, array $messages = []): array
    {
        $validator = Validator::make($request->all(), $rules, $messages);

        if ($validator->fails()) {
            throw new \SelfUpi\Core\ValidationException($validator->firstErrors());
        }

        return $validator->validated();
    }

    /** @return array<string, mixed> */
    protected function requireMerchant(): array
    {
        $merchant = Auth::merchant();

        if ($merchant === null) {
            throw new HttpException(403, 'No merchant profile is linked to this account.', 'no_merchant');
        }

        return $merchant;
    }

    /** @return array<string, mixed> */
    protected function requireUser(): array
    {
        $user = Auth::user();

        if ($user === null) {
            throw new HttpException(401, 'Please sign in.', 'unauthenticated');
        }

        return $user;
    }

    protected function page(Request $request, int $max = PHP_INT_MAX): int
    {
        $page = (int) $request->query('page', 1);

        return max(1, min($page, $max));
    }
}
