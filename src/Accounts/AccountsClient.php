<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts;

use GiorgiGrdzelidze\TbcSdk\Accounts\Endpoints\BalanceEndpoint;
use GiorgiGrdzelidze\TbcSdk\Accounts\Endpoints\MovementsEndpoint;
use GiorgiGrdzelidze\TbcSdk\Accounts\Endpoints\StatementEndpoint;
use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;

/**
 * BIS Accounts: movements, statements and balances (scope bab_accounts).
 */
final class AccountsClient
{
    private ?MovementsEndpoint $movementsEndpoint = null;

    private ?StatementEndpoint $statementEndpoint = null;

    private ?BalanceEndpoint $balanceEndpoint = null;

    public function __construct(
        private readonly HttpClientContract $http,
        private readonly string $baseUrl,
    ) {}

    /**
     * Account movements (transaction history).
     */
    public function movements(): MovementsEndpoint
    {
        return $this->movementsEndpoint ??= new MovementsEndpoint($this->http, $this->baseUrl);
    }

    /**
     * Statement summaries.
     */
    public function statement(): StatementEndpoint
    {
        return $this->statementEndpoint ??= new StatementEndpoint($this->http, $this->baseUrl);
    }

    /**
     * Account balances.
     */
    public function balance(): BalanceEndpoint
    {
        return $this->balanceEndpoint ??= new BalanceEndpoint($this->http, $this->baseUrl);
    }
}
