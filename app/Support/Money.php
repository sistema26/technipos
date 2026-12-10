<?php

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    public const int MONEY_SCALE = 2;

    public const int QUANTITY_SCALE = 4;

    public const int INTERNAL_SCALE = 8;

    /**
     * Normalize a numeric string or integer into a bcmath-safe decimal string.
     */
    public static function normalize(string|int $value, int $scale = self::MONEY_SCALE): string
    {
        if (is_int($value)) {
            $normalized = (string) $value;
        } else {
            $normalized = trim(str_replace(',', '', $value));
        }

        if ($normalized === '' || ! preg_match('/^[+-]?\d+(?:\.\d+)?$/', $normalized)) {
            throw new InvalidArgumentException("Invalid decimal value provided to Money: '{$value}'.");
        }

        if (str_starts_with($normalized, '+')) {
            $normalized = substr($normalized, 1);
        }

        $result = bcadd($normalized, '0', $scale);

        return self::normalizeZero($result, $scale);
    }

    public static function add(string|int $a, string|int $b, int $scale = self::MONEY_SCALE): string
    {
        $left = self::normalize($a, max($scale + 4, self::INTERNAL_SCALE));
        $right = self::normalize($b, max($scale + 4, self::INTERNAL_SCALE));

        return self::round(bcadd($left, $right, max($scale + 4, self::INTERNAL_SCALE)), $scale);
    }

    public static function sub(string|int $a, string|int $b, int $scale = self::MONEY_SCALE): string
    {
        $left = self::normalize($a, max($scale + 4, self::INTERNAL_SCALE));
        $right = self::normalize($b, max($scale + 4, self::INTERNAL_SCALE));

        return self::round(bcsub($left, $right, max($scale + 4, self::INTERNAL_SCALE)), $scale);
    }

    public static function mul(string|int $a, string|int $b, int $scale = self::MONEY_SCALE): string
    {
        $left = self::normalize($a, max($scale + 4, self::INTERNAL_SCALE));
        $right = self::normalize($b, max($scale + 4, self::INTERNAL_SCALE));

        return self::round(bcmul($left, $right, max($scale + 4, self::INTERNAL_SCALE)), $scale);
    }

    public static function div(string|int $a, string|int $b, int $scale = self::MONEY_SCALE): string
    {
        $left = self::normalize($a, max($scale + 4, self::INTERNAL_SCALE));
        $right = self::normalize($b, max($scale + 4, self::INTERNAL_SCALE));

        if (bccomp($right, '0', max($scale + 4, self::INTERNAL_SCALE)) === 0) {
            throw new InvalidArgumentException('Division by zero in Money::div().');
        }

        return self::round(bcdiv($left, $right, max($scale + 4, self::INTERNAL_SCALE)), $scale);
    }

    /**
     * Exact HALF_UP rounding using pure bcmath arithmetic (no floats).
     */
    public static function round(string|int $value, int $scale = self::MONEY_SCALE): string
    {
        if ($scale < 0) {
            throw new InvalidArgumentException('Rounding scale must be >= 0.');
        }

        $workScale = max($scale + 6, self::INTERNAL_SCALE);
        $normalized = self::normalize($value, $workScale);

        $half = $scale === 0
            ? '0.5'
            : '0.'.str_repeat('0', $scale).'5';

        $cmp = bccomp($normalized, '0', $workScale);

        if ($cmp > 0) {
            $shifted = bcadd($normalized, $half, $workScale);
        } elseif ($cmp < 0) {
            $shifted = bcsub($normalized, $half, $workScale);
        } else {
            return self::normalizeZero('0', $scale);
        }

        $truncated = bcadd($shifted, '0', $scale);

        return self::normalizeZero($truncated, $scale);
    }

    public static function compare(string|int $a, string|int $b, int $scale = self::QUANTITY_SCALE): int
    {
        $workScale = max($scale, self::INTERNAL_SCALE);

        return bccomp(
            self::normalize($a, $workScale),
            self::normalize($b, $workScale),
            $scale
        );
    }

    public static function percentage(string|int $amount, string|int $percent, int $scale = self::MONEY_SCALE): string
    {
        $workScale = max($scale + 4, self::INTERNAL_SCALE);
        $product = bcmul(
            self::normalize($amount, $workScale),
            self::normalize($percent, $workScale),
            $workScale
        );

        return self::round(bcdiv($product, '100', $workScale), $scale);
    }

    /**
     * Calculate gross margin percentage: ((salePrice - cost) / salePrice) * 100.
     */
    public static function marginPercent(string|int $salePrice, string|int $cost, int $scale = self::MONEY_SCALE): string
    {
        $workScale = max($scale + 4, self::INTERNAL_SCALE);
        $price = self::normalize($salePrice, $workScale);

        if (bccomp($price, '0', $workScale) <= 0) {
            return self::normalizeZero('0', $scale);
        }

        $profit = bcsub($price, self::normalize($cost, $workScale), $workScale);
        $ratio = bcdiv($profit, $price, $workScale);

        return self::round(bcmul($ratio, '100', $workScale), $scale);
    }

    /**
     * Format a decimal amount with currency symbol and thousands separators without float conversion.
     */
    public static function format(string|int $amount, string $symbol = 'C$', int $scale = self::MONEY_SCALE): string
    {
        $rounded = self::round($amount, $scale);
        $isNegative = str_starts_with($rounded, '-');
        $unsigned = ltrim($rounded, '-');

        $parts = explode('.', $unsigned, 2);
        $intPart = $parts[0];
        $decPart = $parts[1] ?? '';

        $formattedInt = self::addThousandsSeparators($intPart);
        $number = $scale > 0
            ? $formattedInt.'.'.str_pad($decPart, $scale, '0')
            : $formattedInt;

        $prefix = $isNegative ? '-' : '';

        return $symbol !== '' ? "{$prefix}{$symbol}{$number}" : "{$prefix}{$number}";
    }

    private static function normalizeZero(string $value, int $scale): string
    {
        if (bccomp($value, '0', $scale) === 0) {
            return bcadd('0', '0', $scale);
        }

        return $value;
    }

    private static function addThousandsSeparators(string $digits): string
    {
        $reversed = strrev($digits);
        $chunks = str_split($reversed, 3);

        return strrev(implode(',', $chunks));
    }
}
