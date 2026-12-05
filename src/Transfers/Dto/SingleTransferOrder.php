<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\ChargeDetails;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType;
use GiorgiGrdzelidze\TbcSdk\Transfers\Support\TransferRules;

/**
 * One order of POST /bab/v1/transfers/single.
 *
 * Give every order a transferExternalId: TBC refuses a second order with the same
 * id, and the id finds the order again when the answer was lost. It is trimmed
 * here and must be 1 to 64 letters, digits, ".", "_" or "-".
 */
final readonly class SingleTransferOrder
{
    public ?string $transferExternalId;

    /**
     * @throws TbcInvalidArgumentException
     */
    public function __construct(
        public AccountIdentification $debitAccount,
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
        int|string|null $transferExternalId = null,
        public ?string $intermediaryBankCode = null,
        public ?string $intermediaryBankName = null,
    ) {
        [$this->transferExternalId, $errors] = TransferRules::externalId($transferExternalId, 'order.transferExternalId');
        $errors = [...$errors, ...TransferRules::order($this, 'order')];

        if ($errors !== []) {
            throw TbcInvalidArgumentException::fromErrors('Invalid transfer order', $errors);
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
            'transferExternalId' => $this->transferExternalId,
            'documentNumber' => $this->documentNumber,
            'position' => $this->position,
            'debitAccount' => $this->debitAccount->toArray(),
            'creditAccount' => $this->creditAccount?->toArray(),
            'amount' => $this->amount->toArray(),
            'description' => $this->description,
            'additionalDescription' => $this->additionalDescription,
            'beneficiaryName' => $this->beneficiaryName,
            'beneficiaryTaxCode' => $this->beneficiaryTaxCode,
            'beneficiaryAddress' => $this->beneficiaryAddress,
            'beneficiaryBankCode' => $this->beneficiaryBankCode,
            'beneficiaryBankName' => $this->beneficiaryBankName,
            'intermediaryBankCode' => $this->intermediaryBankCode,
            'intermediaryBankName' => $this->intermediaryBankName,
            'chargeDetails' => $this->chargeDetails?->value,
            'taxpayerCode' => $this->taxpayerCode,
            'taxpayerName' => $this->taxpayerName,
            'treasuryCode' => $this->treasuryCode,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
