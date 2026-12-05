<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Value;

/**
 * Answer of POST /bab/v1/transfers/batch.
 */
final readonly class BatchTransferResultDto
{
    public function __construct(
        public int $batchTransferId,
        public ?string $batchTransferExternalId = null,
    ) {}

    /**
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException When batchTransferId is missing.
     */
    public static function fromArray(array $data, ?string $batchTransferExternalId = null): self
    {
        return new self(
            batchTransferId: Value::requiredInt($data, 'batchTransferId', 'the batch import'),
            batchTransferExternalId: $batchTransferExternalId,
        );
    }

    /**
     * @return array{batchTransferId: int, batchTransferExternalId: string|null}
     */
    public function toArray(): array
    {
        return ['batchTransferId' => $this->batchTransferId, 'batchTransferExternalId' => $this->batchTransferExternalId];
    }
}
