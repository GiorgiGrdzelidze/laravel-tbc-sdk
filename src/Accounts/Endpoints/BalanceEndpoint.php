<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Endpoints;

use GiorgiGrdzelidze\TbcSdk\Accounts\Dto\BalanceDto;
use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;

/**
 * GET /bab/v1/accounts/{iban}/balances/{currency}.
 */
final class BalanceEndpoint
{
    public function __construct(
        private readonly HttpClientContract $http,
        private readonly string $baseUrl,
    ) {}

    /**
     * Current balance, available balance and overdraft limit of one account in one currency.
     *
     * @throws TbcInvalidArgumentException
     * @throws TbcUnexpectedResponseException
     */
    public function get(string $iban, string $currency): BalanceDto
    {
        $iban = trim($iban);
        $currency = trim($currency);

        if ($iban === '' || $currency === '') {
            throw new TbcInvalidArgumentException('The IBAN and the currency are required.');
        }

        $url = $this->baseUrl.'/bab/v1/accounts/'.rawurlencode($iban).'/balances/'.rawurlencode($currency);

        return BalanceDto::fromArray($this->http->get('accounts', $url), $iban, $currency);
    }
}
