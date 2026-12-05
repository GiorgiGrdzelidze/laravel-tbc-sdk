<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Support\Amount;
use GiorgiGrdzelidze\TbcSdk\Support\JsonNumber;
use GiorgiGrdzelidze\TbcSdk\Transfers\Support\TransferRules;

/**
 * Transfer amount and currency.
 *
 * The amount is a decimal string such as "125.50" (or an integer): greater than
 * 0, at most 13 digits before the point and 2 after it. It is sent to TBC as a
 * JSON number written exactly as given; it never passes through float.
 */
final readonly class Money
{
    public string $amount;

    public string $currency;

    /**
     * @throws TbcInvalidArgumentException
     */
    public function __construct(string|int $amount, string $currency)
    {
        $this->amount = trim((string) $amount);
        $this->currency = trim($currency);

        $errors = TransferRules::money($this, 'amount');
        if ($errors !== []) {
            throw TbcInvalidArgumentException::fromErrors('Invalid amount', $errors);
        }
    }

    /**
     * An amount given in minor units, e.g. 12550 tetri is "125.50".
     *
     * @throws TbcInvalidArgumentException
     */
    public static function fromMinorUnits(int $minorUnits, string $currency): self
    {
        if ($minorUnits < 1) {
            throw TbcInvalidArgumentException::fromErrors('Invalid amount', ['amount.amount must be greater than 0.']);
        }

        $digits = str_pad((string) $minorUnits, 3, '0', STR_PAD_LEFT);

        return new self(substr($digits, 0, -2).'.'.substr($digits, -2), $currency);
    }

    /**
     * The amount in minor units, e.g. "125.50" is 12550.
     */
    public function minorUnits(): int
    {
        return Amount::minorUnits($this->amount);
    }

    /**
     * The amount as sent: a JsonNumber, which the SDK writes as the exact JSON number.
     *
     * @return array{amount: JsonNumber, currency: string}
     */
    public function toArray(): array
    {
        return [
            'amount' => new JsonNumber($this->amount),
            'currency' => $this->currency,
        ];
    }
}
