<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Support;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;

/**
 * Exact helpers for the decimal strings the SDK uses for money.
 *
 * Nothing here goes through float.
 */
final class Amount
{
    /** Most digits an amount may be written with, before and after the point together. */
    public const MAX_DIGITS = 40;

    /** Largest exponent, either way, that is written out. */
    public const MAX_EXPONENT = 40;

    /** Most decimal places minor units can be asked for; an int holds 18 digits safely. */
    public const MAX_DECIMALS = 18;

    private const DECIMAL = '/^(-?)(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d+))?\z/';

    /**
     * The amount in minor units, e.g. "125.50" is 12550 tetri.
     *
     * @throws TbcInvalidArgumentException When the amount is not a decimal within the limits of parse(), has more
     *                                     decimal places than $decimals, or does not fit an int.
     */
    public static function minorUnits(string $amount, int $decimals = 2): int
    {
        if ($decimals < 0 || $decimals > self::MAX_DECIMALS) {
            throw new TbcInvalidArgumentException('Minor units take 0 to '.self::MAX_DECIMALS." decimal places, got {$decimals}.");
        }

        $normalized = self::parse($amount);
        if ($normalized === null || preg_match(self::DECIMAL, $normalized, $parts) !== 1) {
            throw self::notAnAmount($amount);
        }
        $negative = $parts[1] === '-';
        $fraction = $parts[3] ?? '';

        if (strlen($fraction) > $decimals && trim(substr($fraction, $decimals), '0') !== '') {
            throw new TbcInvalidArgumentException("'{$amount}' has more than {$decimals} decimal places.");
        }

        $digits = ltrim($parts[2].str_pad(substr($fraction, 0, $decimals), $decimals, '0'), '0');
        $digits = $digits === '' ? '0' : $digits;

        $limit = $negative ? '9223372036854775808' : (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($limit) || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            throw new TbcInvalidArgumentException("'{$amount}' is too large for minor units.");
        }

        if ($negative && $digits === '9223372036854775808') {
            return PHP_INT_MIN;
        }

        return $negative ? -(int) $digits : (int) $digits;
    }

    /**
     * The amount with its sign flipped; zero stays as it is.
     *
     * @throws TbcInvalidArgumentException
     */
    public static function negate(string $amount): string
    {
        $normalized = self::parse($amount) ?? throw self::notAnAmount($amount);

        if (str_starts_with($normalized, '-')) {
            return substr($normalized, 1);
        }

        return trim($normalized, '0.') === '' ? $normalized : '-'.$normalized;
    }

    /**
     * An exact decimal string from a decoded JSON value, or null when the value is not a number.
     *
     * Integers and decimal strings are kept digit for digit; exponent notation is
     * written out. A float, which only a caller's own json_decode() produces, is
     * written with the fewest digits that read back as the same float.
     *
     * A number written with more than MAX_DIGITS digits, or with an exponent
     * beyond MAX_EXPONENT either way, is not read: null.
     *
     * @internal
     */
    public static function parse(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return is_finite($value) ? self::parse(self::shortest($value)) : null;
        }

        if (! is_string($value)) {
            return null;
        }

        if (strlen($value) > 4 * self::MAX_DIGITS) {
            return null;
        }

        $value = trim($value);
        if (preg_match(self::DECIMAL, $value, $parts) !== 1) {
            return null;
        }

        if (strlen($parts[2]) + strlen($parts[3] ?? '') > self::MAX_DIGITS) {
            return null;
        }

        if (! isset($parts[4])) {
            return $value;
        }

        $exponent = ltrim($parts[4], '+-');
        if (strlen(ltrim($exponent, '0')) > strlen((string) self::MAX_EXPONENT) || (int) $exponent > self::MAX_EXPONENT) {
            return null;
        }

        return self::expand($parts[1], $parts[2], $parts[3], (int) $parts[4]);
    }

    private static function notAnAmount(string $amount): TbcInvalidArgumentException
    {
        $shown = strlen($amount) > 64 ? substr($amount, 0, 64).'...' : $amount;

        return new TbcInvalidArgumentException("'{$shown}' is not a decimal amount of at most ".self::MAX_DIGITS.' digits.');
    }

    private static function expand(string $sign, string $integer, string $fraction, int $exponent): string
    {
        $digits = $integer.$fraction;
        $point = strlen($integer) + $exponent;

        if ($point <= 0) {
            $whole = '0';
            $decimals = str_repeat('0', -$point).$digits;
        } elseif ($point >= strlen($digits)) {
            $whole = $digits.str_repeat('0', $point - strlen($digits));
            $decimals = '';
        } else {
            $whole = substr($digits, 0, $point);
            $decimals = substr($digits, $point);
        }

        $whole = ltrim($whole, '0');
        $whole = $whole === '' ? '0' : $whole;
        $decimals = rtrim($decimals, '0');

        return $sign.$whole.($decimals === '' ? '' : '.'.$decimals);
    }

    private static function shortest(float $value): string
    {
        for ($precision = 1; $precision <= 17; $precision++) {
            $candidate = sprintf('%.'.$precision.'G', $value);
            if ((float) $candidate === $value) {
                return $candidate;
            }
        }

        return sprintf('%.17G', $value);
    }
}
