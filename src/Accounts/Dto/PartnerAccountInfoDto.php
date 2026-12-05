<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Dto;

use GiorgiGrdzelidze\TbcSdk\Accounts\Enums\IdentificationDocumentType;
use GiorgiGrdzelidze\TbcSdk\Support\Value;

/**
 * The counterparty of a movement: account, bank and identification.
 */
final readonly class PartnerAccountInfoDto
{
    public function __construct(
        public ?string $accountIban = null,
        public ?string $bankCode = null,
        public ?string $bankName = null,
        public ?string $treasuryCode = null,
        public ?string $partnerName = null,
        public ?int $docTypeId = null,
        public ?string $personalNumber = null,
        public ?string $documentNumber = null,
        public ?string $taxCode = null,
    ) {}

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            accountIban: Value::string($data['accountIban'] ?? null),
            bankCode: Value::string($data['bankCode'] ?? null),
            bankName: Value::string($data['bankName'] ?? null),
            treasuryCode: Value::string($data['treasuryCode'] ?? null),
            partnerName: Value::string($data['partnerName'] ?? null),
            docTypeId: Value::int($data['docTypeId'] ?? null),
            personalNumber: Value::string($data['personalNumber'] ?? null),
            documentNumber: Value::string($data['documentNumber'] ?? null),
            taxCode: Value::string($data['taxCode'] ?? null),
        );
    }

    /**
     * The identification document type, when the code is a known one.
     */
    public function documentType(): ?IdentificationDocumentType
    {
        return $this->docTypeId === null ? null : IdentificationDocumentType::tryFrom($this->docTypeId);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'accountIban' => $this->accountIban,
            'bankCode' => $this->bankCode,
            'bankName' => $this->bankName,
            'treasuryCode' => $this->treasuryCode,
            'partnerName' => $this->partnerName,
            'docTypeId' => $this->docTypeId,
            'personalNumber' => $this->personalNumber,
            'documentNumber' => $this->documentNumber,
            'taxCode' => $this->taxCode,
        ];
    }
}
