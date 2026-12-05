<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Endpoints;

use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConnectionException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcSdkException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcTransferOutcomeUnknownException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Value;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransfer;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransferResultDto;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\TransferStatusDto;
use GiorgiGrdzelidze\TbcSdk\Transfers\Support\Identifier;
use Throwable;

/**
 * Batch transfers: import (one batch of up to 1000 orders), status, id lookup.
 */
final class BatchTransfersEndpoint
{
    public function __construct(
        private readonly HttpClientContract $http,
        private readonly string $baseUrl,
    ) {}

    /**
     * Create one batch and return the bank's batch transfer id.
     *
     * The request is sent once. When its outcome is unknown the batch may exist:
     * TbcTransferOutcomeUnknownException is thrown, and the batch must be looked
     * up with findId() and its batchTransferExternalId before it is sent again.
     *
     * @throws TbcTransferOutcomeUnknownException
     */
    public function import(BatchTransfer $batch): BatchTransferResultDto
    {
        $externalIds = $batch->batchTransferExternalId === null ? [] : [$batch->batchTransferExternalId];

        try {
            $data = $this->http->post('transfers', $this->baseUrl.'/bab/v1/transfers/batch', $batch->toArray());

            return BatchTransferResultDto::fromArray($data, $batch->batchTransferExternalId);
        } catch (TbcSdkException $e) {
            throw TbcTransferOutcomeUnknownException::causedBy($e) ? new TbcTransferOutcomeUnknownException($externalIds, $e) : $e;
        } catch (Throwable $e) {
            throw new TbcTransferOutcomeUnknownException(
                $externalIds,
                TbcConnectionException::causedBy('POST', $this->baseUrl.'/bab/v1/transfers/batch', $e),
            );
        }
    }

    /**
     * Status of a batch and of each of its orders.
     *
     * @throws TbcInvalidArgumentException
     * @throws TbcUnexpectedResponseException
     */
    public function status(int|string $batchTransferId): TransferStatusDto
    {
        $id = Identifier::internal($batchTransferId, 'batchTransferId');

        return TransferStatusDto::fromArray(
            $this->http->get('transfers', $this->baseUrl.'/bab/v1/transfers/batch/'.$id.'/status'),
        );
    }

    /**
     * The bank's batch id for the batchTransferExternalId sent with the batch.
     *
     * @throws TbcInvalidArgumentException
     * @throws TbcUnexpectedResponseException
     */
    public function findId(int|string $batchTransferExternalId): int
    {
        $id = Identifier::external($batchTransferExternalId, 'batchTransferExternalId');
        $data = $this->http->get('transfers', $this->baseUrl.'/bab/v1/transfers/batch/'.$id);

        return Value::int($data['batchId'] ?? $data['batchTransferId'] ?? null)
            ?? throw Value::missing('batchId', 'the batch id lookup');
    }
}
