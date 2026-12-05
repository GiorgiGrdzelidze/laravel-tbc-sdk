<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Support;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;

/**
 * Casts for response values: lenient for optional fields, strict for the ones a
 * result cannot do without.
 *
 * @internal
 */
final class Value
{
    public static function string(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    public static function int(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+\z/', trim($value)) === 1) {
            $int = filter_var(trim($value), FILTER_VALIDATE_INT);

            return $int === false ? null : $int;
        }

        if (is_float($value) && floor($value) === $value && abs($value) < 2 ** 53) {
            return (int) $value;
        }

        return null;
    }

    public static function bool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === 0 || $value === 1) {
            return $value === 1;
        }

        if (is_string($value)) {
            return match (strtolower(trim($value))) {
                'true', '1' => true,
                'false', '0' => false,
                default => null,
            };
        }

        return null;
    }

    /**
     * An optional amount: null when absent, an exact decimal string when present.
     *
     * @throws TbcUnexpectedResponseException When the value is present but not a number.
     */
    public static function amount(mixed $value, string $field, string $context): ?string
    {
        if ($value === null) {
            return null;
        }

        return Amount::parse($value) ?? throw self::missing($field, $context);
    }

    /**
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException
     */
    public static function requiredAmount(array $data, string $field, string $context): string
    {
        return Amount::parse($data[$field] ?? null) ?? throw self::missing($field, $context);
    }

    /**
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException
     */
    public static function requiredString(array $data, string $field, string $context): string
    {
        $value = self::string($data[$field] ?? null);

        return $value !== null && trim($value) !== '' ? $value : throw self::missing($field, $context);
    }

    /**
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException
     */
    public static function requiredInt(array $data, string $field, string $context): int
    {
        return self::int($data[$field] ?? null) ?? throw self::missing($field, $context);
    }

    /**
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException
     */
    public static function requiredBool(array $data, string $field, string $context): bool
    {
        return self::bool($data[$field] ?? null) ?? throw self::missing($field, $context);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     *
     * @throws TbcUnexpectedResponseException
     */
    public static function requiredArray(array $data, string $field, string $context): array
    {
        $value = $data[$field] ?? null;

        return is_array($value) ? $value : throw self::missing($field, $context);
    }

    /**
     * @return array<mixed>
     */
    public static function array(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    public static function missing(string $field, string $context): TbcUnexpectedResponseException
    {
        return new TbcUnexpectedResponseException("TBC answered {$context} without a valid {$field}.");
    }
}
