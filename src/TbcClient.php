<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk;

use GiorgiGrdzelidze\TbcSdk\Accounts\AccountsClient;
use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\TbcSdk\Support\TbcConfig;
use GiorgiGrdzelidze\TbcSdk\Transfers\TransfersClient;

/**
 * Entry point of the TBC SDK: Business Integration Services (BIS) accounts and transfers.
 */
final class TbcClient
{
    private ?AccountsClient $accountsClient = null;

    private ?TransfersClient $transfersClient = null;

    public function __construct(
        private readonly HttpClientContract $http,
        private readonly TbcConfig $config,
    ) {}

    /**
     * BIS Accounts: movements, statements and balances.
     */
    public function accounts(): AccountsClient
    {
        return $this->accountsClient ??= new AccountsClient($this->http, $this->config->baseUrl);
    }

    /**
     * BIS Transfers: single and batch transfer orders, their status and id lookups.
     */
    public function transfers(): TransfersClient
    {
        return $this->transfersClient ??= new TransfersClient($this->http, $this->config->baseUrl);
    }

    /**
     * The resolved configuration. It never holds the client secret.
     */
    public function config(): TbcConfig
    {
        return $this->config;
    }
}
