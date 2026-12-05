<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Endpoints;

use DateTimeInterface;
use GiorgiGrdzelidze\TbcSdk\Accounts\Dto\StatementDto;
use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;

/**
 * GET /bab/v1/accounts/statements: opening and closing balance, credit and debit sums.
 */
final class StatementEndpoint
{
    public function __construct(
        private readonly HttpClientContract $http,
        private readonly string $baseUrl,
    ) {}

    /**
     * Statement summary of one account and currency for a period (dates only).
     *
     * @throws TbcInvalidArgumentException
     * @throws TbcUnexpectedResponseException
     */
    public function get(
        string $accountNumber,
        string $currency,
        DateTimeInterface $from,
        DateTimeInterface $to,
    ): StatementDto {
        $accountNumber = trim($accountNumber);
        $currency = trim($currency);

        if ($accountNumber === '' || $currency === '') {
            throw new TbcInvalidArgumentException('AccountNumber and AccountCurrencyCode are required.');
        }

        if ($from->format('Y-m-d') > $to->format('Y-m-d')) {
            throw new TbcInvalidArgumentException('PeriodFrom is after PeriodTo.');
        }

        $data = $this->http->get('accounts', $this->baseUrl.'/bab/v1/accounts/statements', [
            'AccountNumber' => $accountNumber,
            'AccountCurrencyCode' => $currency,
            'PeriodFrom' => $from->format('Y-m-d'),
            'PeriodTo' => $to->format('Y-m-d'),
        ]);

        return StatementDto::fromArray($data, $accountNumber, $currency);
    }
}
