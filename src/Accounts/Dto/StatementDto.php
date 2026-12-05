<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Amount;
use GiorgiGrdzelidze\TbcSdk\Support\Value;

/**
 * Statement summary of GET /bab/v1/accounts/statements. Amounts are exact decimal strings.
 */
final readonly class StatementDto
{
    public function __construct(
        public ?string $openingDate,
        public string $openingBalance,
        public ?string $closingDate,
        public string $closingBalance,
        public string $creditSum,
        public string $debitSum,
        public string $currency,
        public string $accountNumber,
    ) {}

    /**
     * The account and currency of the request stand in when TBC does not echo them.
     *
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException When a balance or sum is missing or not a number.
     */
    public static function fromArray(array $data, string $accountNumber = '', string $currency = ''): self
    {
        $context = 'the statement request';

        return new self(
            openingDate: Value::string($data['openingDate'] ?? null),
            openingBalance: Value::requiredAmount($data, 'openingBalance', $context),
            closingDate: Value::string($data['closingDate'] ?? null),
            closingBalance: Value::requiredAmount($data, 'closingBalance', $context),
            creditSum: Value::requiredAmount($data, 'creditSum', $context),
            debitSum: Value::requiredAmount($data, 'debitSum', $context),
            currency: Value::string($data['currency'] ?? null) ?? $currency,
            accountNumber: Value::string($data['accountNumber'] ?? null) ?? $accountNumber,
        );
    }

    public function openingBalanceInMinorUnits(): int
    {
        return Amount::minorUnits($this->openingBalance);
    }

    public function closingBalanceInMinorUnits(): int
    {
        return Amount::minorUnits($this->closingBalance);
    }

    public function creditSumInMinorUnits(): int
    {
        return Amount::minorUnits($this->creditSum);
    }

    public function debitSumInMinorUnits(): int
    {
        return Amount::minorUnits($this->debitSum);
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'openingDate' => $this->openingDate,
            'openingBalance' => $this->openingBalance,
            'closingDate' => $this->closingDate,
            'closingBalance' => $this->closingBalance,
            'creditSum' => $this->creditSum,
            'debitSum' => $this->debitSum,
            'currency' => $this->currency,
            'accountNumber' => $this->accountNumber,
        ];
    }
}
