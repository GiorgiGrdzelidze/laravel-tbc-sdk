<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Transfers\Support\TransferRules;

/**
 * Account number (IBAN) and account currency of a debit or credit account.
 */
final readonly class AccountIdentification
{
    public string $accountNumber;

    public string $accountCurrencyCode;

    /**
     * @throws TbcInvalidArgumentException
     */
    public function __construct(string $accountNumber, string $accountCurrencyCode)
    {
        $this->accountNumber = trim($accountNumber);
        $this->accountCurrencyCode = trim($accountCurrencyCode);

        $errors = TransferRules::account($this, 'account');
        if ($errors !== []) {
            throw TbcInvalidArgumentException::fromErrors('Invalid account', $errors);
        }
    }

    /**
     * @return array{accountNumber: string, accountCurrencyCode: string}
     */
    public function toArray(): array
    {
        return [
            'accountNumber' => $this->accountNumber,
            'accountCurrencyCode' => $this->accountCurrencyCode,
        ];
    }
}
