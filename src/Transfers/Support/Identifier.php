<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Support;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;

/**
 * Checks ids that go into a URL path.
 *
 * @internal
 */
final class Identifier
{
    /**
     * A bank-assigned id, which TBC documents as an integer.
     *
     * @throws TbcInvalidArgumentException
     */
    public static function internal(int|string $id, string $name): string
    {
        $id = trim((string) $id);

        if (preg_match('/^[1-9]\d{0,18}\z/', $id) !== 1 || filter_var($id, FILTER_VALIDATE_INT) === false) {
            throw new TbcInvalidArgumentException("{$name} must be a positive integer, got '{$id}'.");
        }

        return $id;
    }

    /**
     * A client-assigned external id, by the same rule as when it was sent.
     *
     * @throws TbcInvalidArgumentException
     */
    public static function external(int|string $id, string $name): string
    {
        [$id, $errors] = TransferRules::externalId($id, $name);

        if ($errors !== [] || $id === null) {
            throw TbcInvalidArgumentException::fromErrors("Invalid {$name}", $errors);
        }

        return rawurlencode($id);
    }
}
