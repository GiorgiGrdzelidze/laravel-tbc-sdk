<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Value;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\BatchTransferStatus;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\SingleTransferStatus;

/**
 * Answer of the single and batch transfer status endpoints.
 *
 * The overall status is kept as the string TBC sends; status values outside the
 * documented lists (the examples show "Completed") are kept too.
 */
final readonly class TransferStatusDto
{
    /**
     * @param  list<TransferStatusDetailDto>  $batchTransferData
     * @param  array<mixed>  $raw
     */
    public function __construct(
        public string $status,
        public ?TransferStatusDetailDto $singleTransferData,
        public array $batchTransferData,
        public array $raw = [],
    ) {}

    /**
     * The guide names the single order "singleTransferData", the API reference
     * "transferData"; both are read.
     *
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException When status is missing or an order entry is not an object.
     */
    public static function fromArray(array $data): self
    {
        $single = $data['singleTransferData'] ?? $data['transferData'] ?? null;

        $batch = [];
        foreach (Value::array($data['batchTransferData'] ?? null) as $row) {
            $batch[] = is_array($row) ? TransferStatusDetailDto::fromArray($row) : throw Value::missing('batchTransferData entry', 'the transfer status');
        }

        return new self(
            status: Value::requiredString($data, 'status', 'the transfer status'),
            singleTransferData: is_array($single) ? TransferStatusDetailDto::fromArray($single) : null,
            batchTransferData: $batch,
            raw: $data,
        );
    }

    /**
     * The overall status as a documented single transfer status, when it is one.
     */
    public function singleStatus(): ?SingleTransferStatus
    {
        return SingleTransferStatus::tryFrom($this->status);
    }

    /**
     * The overall status as a documented batch status, when it is one.
     */
    public function batchStatus(): ?BatchTransferStatus
    {
        return BatchTransferStatus::tryFrom($this->status);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'singleTransferData' => $this->singleTransferData?->toArray(),
            'batchTransferData' => array_map(static fn (TransferStatusDetailDto $d): array => $d->toArray(), $this->batchTransferData),
        ];
    }
}
