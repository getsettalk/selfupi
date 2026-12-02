<?php

declare(strict_types=1);

namespace SelfUpi\Support;

use SelfUpi\Core\Auth;
use SelfUpi\Core\Config;

/**
 * Display formatting.
 *
 * Everything is stored in UTC. Humans read it in their own timezone, so every
 * timestamp shown in the UI goes through here — never printed raw.
 */
final class Fmt
{
    private static ?string $tz = null;

    public static function timezone(): string
    {
        if (self::$tz !== null) {
            return self::$tz;
        }

        $user = Auth::user();
        $zone = is_array($user) && is_string($user['timezone'] ?? null) && $user['timezone'] !== ''
            ? $user['timezone']
            : Config::string('app.timezone', 'Asia/Kolkata');

        if (!in_array($zone, timezone_identifiers_list(), true)) {
            $zone = 'UTC';
        }

        return self::$tz = $zone;
    }

    /** Forget the cached zone (used when the signed-in user changes). */
    public static function flush(): void
    {
        self::$tz = null;
    }

    private static function parse(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))
                ->setTimezone(new \DateTimeZone(self::timezone()));
        } catch (\Throwable) {
            return null;
        }
    }

    /** "02 Dec 2026, 9:31 am" */
    public static function moment(mixed $value, string $fallback = '—'): string
    {
        $date = self::parse($value);

        return $date === null ? $fallback : $date->format('d M Y, g:i a');
    }

    /** "02 Dec, 9:31 am" — drops the year when it is the current one. */
    public static function short(mixed $value, string $fallback = '—'): string
    {
        $date = self::parse($value);

        if ($date === null) {
            return $fallback;
        }

        $format = $date->format('Y') === gmdate('Y') ? 'd M, g:i a' : 'd M Y, g:i a';

        return $date->format($format);
    }

    /** "02 Dec 2026" */
    public static function day(mixed $value, string $fallback = '—'): string
    {
        $date = self::parse($value);

        return $date === null ? $fallback : $date->format('d M Y');
    }

    /** "3 minutes ago", "in 4 minutes", "just now" */
    public static function relative(mixed $value, string $fallback = '—'): string
    {
        $date = self::parse($value);

        if ($date === null) {
            return $fallback;
        }

        $diff = $date->getTimestamp() - time();
        $future = $diff > 0;
        $seconds = abs($diff);

        $units = [
            [31536000, 'year'],
            [2592000, 'month'],
            [86400, 'day'],
            [3600, 'hour'],
            [60, 'minute'],
        ];

        foreach ($units as [$size, $label]) {
            if ($seconds >= $size) {
                $count = (int) floor($seconds / $size);
                $text = $count . ' ' . $label . ($count === 1 ? '' : 's');

                return $future ? 'in ' . $text : $text . ' ago';
            }
        }

        return $seconds < 10 ? 'just now' : ($future ? 'in a moment' : 'moments ago');
    }

    /** The timezone label shown once per page, so the times are unambiguous. */
    public static function zoneLabel(): string
    {
        try {
            $now = new \DateTimeImmutable('now', new \DateTimeZone(self::timezone()));

            return self::timezone() . ' (UTC' . $now->format('P') . ')';
        } catch (\Throwable) {
            return 'UTC';
        }
    }
}
