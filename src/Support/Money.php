<?php

declare(strict_types=1);

namespace SelfUpi\Support;

/**
 * All money moves through integers (paise). Floats never touch persistence.
 */
final class Money
{
    public static function toPaise(string|int|float $rupees): int
    {
        if (is_int($rupees)) {
            return $rupees * 100;
        }

        $value = is_float($rupees) ? number_format($rupees, 2, '.', '') : trim($rupees);

        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $matches) !== 1) {
            throw new \InvalidArgumentException('Not a valid rupee amount: ' . $value);
        }

        $whole = (int) $matches[1];
        $fraction = isset($matches[2]) ? str_pad($matches[2], 2, '0') : '00';

        return $whole * 100 + (int) $fraction;
    }

    public static function toRupees(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $paise = abs($paise);

        return $sign . intdiv($paise, 100) . '.' . str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function toFloat(int $paise): float
    {
        return round($paise / 100, 2);
    }

    /** Indian grouping: 12,34,567.89 */
    public static function format(int $paise, bool $withSymbol = true): string
    {
        $rupees = self::toRupees($paise);
        [$whole, $fraction] = explode('.', $rupees);

        $negative = str_starts_with($whole, '-');
        $whole = ltrim($whole, '-');

        if (strlen($whole) > 3) {
            $last3 = substr($whole, -3);
            $rest = substr($whole, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) ?? $rest;
            $whole = $rest . ',' . $last3;
        }

        $out = ($negative ? '-' : '') . $whole . '.' . $fraction;

        return $withSymbol ? '₹' . $out : $out;
    }
}
