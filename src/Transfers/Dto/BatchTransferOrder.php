<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\ChargeDetails;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType;
use GiorgiGrdzelidze\TbcSdk\Transfers\Support\TransferRules;

/**
 * One order of a batch. The debit account is set once on the batch.
 */
final readonly class BatchTransferOrder
{
    /**
     * @throws TbcInvalidArgumentException
     */
    public function __construct(
        public TransferType $transferType,
        public Money $amount,
        public string $description,
        public ?AccountIdentification $creditAccount = null,
        public ?int $position = null,
        public ?int $documentNumber = null,
        public ?string $additionalDescription = null,
        public ?string $beneficiaryName = null,
        public ?string $beneficiaryTaxCode = null,
        public ?string $beneficiaryAddress = null,
        public ?string $beneficiaryBankCode = null,
        public ?string $beneficiaryBankName = null,
        public ?ChargeDetails $chargeDetails = null,
        public ?string $taxpayerCode = null,
        public ?string $taxpayerName = null,
        public ?string $treasuryCode = null,
    ) {
        $errors = TransferRules::order($this, 'order');
        if ($errors !== []) {
            throw TbcInvalidArgumentException::fromErrors('Invalid batch transfer order', $errors);
        }
    }

    /**
     * The order as TBC expects it, without empty fields.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'transferType' => $this->transferType->value,
            'documentNumber' => $this->documentNumber,
            'position' => $this->position,
            'amount' => $this->amount->toArray(),
            'description' => $this->description,
            'additionalDescription' => $this->additionalDescription,
            'creditAccount' => $this->creditAccount?->toArray(),
            'beneficiaryName' => $this->beneficiaryName,
            'beneficiaryTaxCode' => $this->beneficiaryTaxCode,
            'beneficiaryBankCode' => $this->beneficiaryBankCode,
            'beneficiaryBankName' => $this->beneficiaryBankName,
            'beneficiaryAddress' => $this->beneficiaryAddress,
            'chargeDetails' => $this->chargeDetails?->value,
            'taxpayerCode' => $this->taxpayerCode,
            'taxpayerName' => $this->taxpayerName,
            'treasuryCode' => $this->treasuryCode,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
