<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers;

use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\TbcSdk\Transfers\Endpoints\BatchTransfersEndpoint;
use GiorgiGrdzelidze\TbcSdk\Transfers\Endpoints\SingleTransfersEndpoint;

/**
 * BIS Transfers (scope bab_transfers).
 *
 * The API creates transfer orders; whether they are executed depends on the
 * signing and confirmation rules set in Business Internet Banking.
 */
final class TransfersClient
{
    private ?SingleTransfersEndpoint $singleEndpoint = null;

    private ?BatchTransfersEndpoint $batchEndpoint = null;

    public function __construct(
        private readonly HttpClientContract $http,
        private readonly string $baseUrl,
    ) {}

    /**
     * Single transfer orders.
     */
    public function single(): SingleTransfersEndpoint
    {
        return $this->singleEndpoint ??= new SingleTransfersEndpoint($this->http, $this->baseUrl);
    }

    /**
     * Batch transfers.
     */
    public function batch(): BatchTransfersEndpoint
    {
        return $this->batchEndpoint ??= new BatchTransfersEndpoint($this->http, $this->baseUrl);
    }
}
