<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Amount;
use GiorgiGrdzelidze\TbcSdk\Support\Value;

/**
 * Balance of GET /bab/v1/accounts/{iban}/balances/{currency}.
 *
 * Amounts are exact decimal strings. Use availableBalance as given: TBC says it
 * must not be derived from the other fields.
 */
final readonly class BalanceDto
{
    public function __construct(
        public string $accountNumber,
        public string $currency,
        public string $currentBalance,
        public string $availableBalance,
        public ?string $overdraftLimit,
    ) {}

    /**
     * TBC does not echo the account, so it comes from the request.
     *
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException When a balance is missing or not a number.
     */
    public static function fromArray(array $data, string $accountNumber, string $currency): self
    {
        $context = 'the balance request';

        return new self(
            accountNumber: $accountNumber,
            currency: Value::string($data['currency'] ?? null) ?? $currency,
            currentBalance: Value::requiredAmount($data, 'currentBalance', $context),
            availableBalance: Value::requiredAmount($data, 'availableBalance', $context),
            overdraftLimit: Value::amount($data['overdraftLimit'] ?? null, 'overdraftLimit', $context),
        );
    }

    public function currentBalanceInMinorUnits(): int
    {
        return Amount::minorUnits($this->currentBalance);
    }

    public function availableBalanceInMinorUnits(): int
    {
        return Amount::minorUnits($this->availableBalance);
    }

    public function overdraftLimitInMinorUnits(): ?int
    {
        return $this->overdraftLimit === null ? null : Amount::minorUnits($this->overdraftLimit);
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'accountNumber' => $this->accountNumber,
            'currency' => $this->currency,
            'currentBalance' => $this->currentBalance,
            'availableBalance' => $this->availableBalance,
            'overdraftLimit' => $this->overdraftLimit,
        ];
    }
}
