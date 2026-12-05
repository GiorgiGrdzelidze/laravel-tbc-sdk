<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Support;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use JsonException;

/**
 * JSON for BIS bodies without passing money through float.
 *
 * Decoding keeps every number with a fraction or an exponent as the string it
 * was sent as, and integers too large for PHP as strings. Encoding writes a
 * JsonNumber as its exact literal.
 *
 * @internal
 */
final class Json
{
    private const TOKEN = '/"(?:[^"\\\\]++|\\\\.)*+"|-?(?:0|[1-9]\d*+)(?:\.\d++)?(?:[eE][+-]?\d++)?/';

    /**
     * The body as an array when it is a JSON object, null otherwise.
     *
     * @return array<mixed>|null
     */
    public static function decodeObject(string $body): ?array
    {
        $trimmed = ltrim(str_starts_with($body, "\u{FEFF}") ? substr($body, 3) : $body, " \t\n\r");
        if (! str_starts_with($trimmed, '{')) {
            return null;
        }

        json_decode($trimmed, true, 512, JSON_BIGINT_AS_STRING);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        $quoted = preg_replace_callback(
            self::TOKEN,
            static function (array $match): string {
                $token = $match[0];
                if ($token[0] === '"' || strpbrk($token, '.eE') === false) {
                    return $token;
                }

                return '"'.$token.'"';
            },
            $trimmed,
        );

        if ($quoted === null) {
            return null;
        }

        $data = json_decode($quoted, true, 512, JSON_BIGINT_AS_STRING);

        return is_array($data) && json_last_error() === JSON_ERROR_NONE ? $data : null;
    }

    /**
     * Encode a request body, writing each JsonNumber as its exact literal.
     *
     * @param  array<mixed>  $data
     *
     * @throws TbcInvalidArgumentException
     */
    public static function encode(array $data): string
    {
        $nonce = bin2hex(random_bytes(8));
        $numbers = [];

        $prepared = self::prepare($data, $nonce, $numbers);

        try {
            $json = json_encode($prepared, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new TbcInvalidArgumentException('The request body cannot be written as JSON: '.$e->getMessage());
        }

        return strtr($json, $numbers);
    }

    /**
     * @param  array<string, string>  $numbers
     */
    private static function prepare(mixed $value, string $nonce, array &$numbers): mixed
    {
        if ($value instanceof JsonNumber) {
            $placeholder = '"@@tbc-number-'.$nonce.'-'.count($numbers).'@@"';
            $numbers[$placeholder] = $value->value;

            return substr($placeholder, 1, -1);
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::prepare($item, $nonce, $numbers);
            }
        }

        return $value;
    }
}
