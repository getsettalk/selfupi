<?php

declare(strict_types=1);

namespace SelfUpi\Core;

final class Csrf
{
    private const KEY = '_csrf_token';

    public static function token(): string
    {
        $token = Session::get(self::KEY);

        if (!is_string($token) || strlen($token) !== 64) {
            $token = Str::token(32);
            Session::put(self::KEY, $token);
        }

        return $token;
    }

    public static function check(Request $request): bool
    {
        $token = Session::get(self::KEY);

        if (!is_string($token)) {
            return false;
        }

        $given = $request->input('_token');

        if (!is_string($given) || $given === '') {
            $given = (string) $request->header('x-csrf-token', '');
        }

        return $given !== '' && hash_equals($token, $given);
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="' . htmlspecialchars(self::token(), ENT_QUOTES) . '">';
    }

    public static function rotate(): void
    {
        Session::put(self::KEY, Str::token(32));
    }
}
