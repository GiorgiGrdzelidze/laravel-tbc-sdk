<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Support;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * A decimal that the SDK writes into a request body as the exact JSON number.
 *
 * Plain json_encode() can only write it through a float; the SDK's own client
 * never does.
 */
final readonly class JsonNumber implements JsonSerializable, Stringable
{
    public string $value;

    /**
     * @throws TbcInvalidArgumentException
     */
    public function __construct(string $value)
    {
        if (preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?\z/', $value) !== 1) {
            throw new TbcInvalidArgumentException("'{$value}' is not a plain decimal number.");
        }

        $this->value = $value;
    }

    public function jsonSerialize(): int|float
    {
        return str_contains($this->value, '.') ? (float) $this->value : (int) $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
