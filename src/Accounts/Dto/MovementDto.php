<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Dto;

use GiorgiGrdzelidze\TbcSdk\Accounts\Enums\MovementStatus;
use GiorgiGrdzelidze\TbcSdk\Accounts\Enums\TransactionType;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Amount;
use GiorgiGrdzelidze\TbcSdk\Support\Value;

/**
 * One account movement (transaction).
 *
 * The movementId ends in .1 for the debit side and .2 for the credit side.
 * The amount is an exact decimal string; dates are the ISO 8601 strings TBC sends.
 */
final readonly class MovementDto
{
    /**
     * @param  array<mixed>  $raw  The untouched record.
     */
    public function __construct(
        public string $movementId,
        public ?string $paymentId,
        public ?string $externalPaymentId,
        public string $amount,
        public string $currency,
        public ?string $purpose,
        public bool $isDebit,
        public CustomerAccountInfoDto $customerAccountInfo,
        public ?string $documentDate,
        public ?string $exchangeRate,
        public ?string $additionalInformation,
        public ?string $opCode,
        public PartnerAccountInfoDto $partnerAccountInfo,
        public ?string $intermediaryBankCode,
        public ?string $intermediaryBankName,
        public ?int $statusCode,
        public ?string $date,
        public ?int $parentExternalPaymentId,
        public ?string $transactionReference,
        public ?string $additionalDescription,
        public ?string $documentNumber,
        public ?string $chargeDetail,
        public ?string $taxpayerCode,
        public ?string $taxpayerName,
        public ?int $transactionType,
        public array $raw = [],
    ) {}

    /**
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException When movementId, amount, currency or isDebit is missing.
     */
    public static function fromArray(array $data): self
    {
        $context = 'a movement';

        return new self(
            movementId: Value::requiredString($data, 'movementId', $context),
            paymentId: Value::string($data['paymentId'] ?? null),
            externalPaymentId: Value::string($data['externalPaymentId'] ?? null),
            amount: Value::requiredAmount($data, 'amount', $context),
            currency: Value::requiredString($data, 'currency', $context),
            purpose: Value::string($data['purpose'] ?? null),
            isDebit: Value::requiredBool($data, 'isDebit', $context),
            customerAccountInfo: CustomerAccountInfoDto::fromArray(Value::array($data['customerAccountInfo'] ?? null)),
            documentDate: Value::string($data['documentDate'] ?? null),
            exchangeRate: Value::string($data['exchangeRate'] ?? null),
            additionalInformation: Value::string($data['additionalInformation'] ?? null),
            opCode: Value::string($data['opCode'] ?? null),
            partnerAccountInfo: PartnerAccountInfoDto::fromArray(Value::array($data['partnerAccountInfo'] ?? null)),
            intermediaryBankCode: Value::string($data['intermediaryBankCode'] ?? null),
            intermediaryBankName: Value::string($data['intermediaryBankName'] ?? null),
            statusCode: Value::int($data['statusCode'] ?? null),
            date: Value::string($data['date'] ?? null),
            parentExternalPaymentId: Value::int($data['parentExternalPaymentId'] ?? null),
            transactionReference: Value::string($data['transactionReference'] ?? null),
            additionalDescription: Value::string($data['additionalDescription'] ?? null),
            documentNumber: Value::string($data['documentNumber'] ?? null),
            chargeDetail: Value::string($data['chargeDetail'] ?? null),
            taxpayerCode: Value::string($data['taxpayerCode'] ?? null),
            taxpayerName: Value::string($data['taxpayerName'] ?? null),
            transactionType: Value::int($data['transactionType'] ?? null),
            raw: $data,
        );
    }

    /**
     * Whether money came into the account.
     */
    public function isCredit(): bool
    {
        return ! $this->isDebit;
    }

    /**
     * The amount with a minus sign for a debit.
     */
    public function signedAmount(): string
    {
        return $this->isDebit ? Amount::negate($this->amount) : $this->amount;
    }

    /**
     * The amount in minor units, e.g. tetri for GEL.
     */
    public function amountInMinorUnits(int $decimals = 2): int
    {
        return Amount::minorUnits($this->amount, $decimals);
    }

    /**
     * The signed amount in minor units, negative for a debit.
     */
    public function signedAmountInMinorUnits(int $decimals = 2): int
    {
        return Amount::minorUnits($this->signedAmount(), $decimals);
    }

    /**
     * The authorization status, when the code is a known one.
     */
    public function status(): ?MovementStatus
    {
        return $this->statusCode === null ? null : MovementStatus::tryFrom($this->statusCode);
    }

    /**
     * Whether the movement is authorized (statusCode 0).
     */
    public function isAuthorized(): bool
    {
        return $this->statusCode === MovementStatus::Authorized->value;
    }

    /**
     * The transaction type, when the code is a known one.
     */
    public function type(): ?TransactionType
    {
        return $this->transactionType === null ? null : TransactionType::tryFrom($this->transactionType);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'movementId' => $this->movementId,
            'paymentId' => $this->paymentId,
            'externalPaymentId' => $this->externalPaymentId,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'purpose' => $this->purpose,
            'isDebit' => $this->isDebit,
            'customerAccountInfo' => $this->customerAccountInfo->toArray(),
            'documentDate' => $this->documentDate,
            'exchangeRate' => $this->exchangeRate,
            'additionalInformation' => $this->additionalInformation,
            'opCode' => $this->opCode,
            'partnerAccountInfo' => $this->partnerAccountInfo->toArray(),
            'intermediaryBankCode' => $this->intermediaryBankCode,
            'intermediaryBankName' => $this->intermediaryBankName,
            'statusCode' => $this->statusCode,
            'date' => $this->date,
            'parentExternalPaymentId' => $this->parentExternalPaymentId,
            'transactionReference' => $this->transactionReference,
            'additionalDescription' => $this->additionalDescription,
            'documentNumber' => $this->documentNumber,
            'chargeDetail' => $this->chargeDetail,
            'taxpayerCode' => $this->taxpayerCode,
            'taxpayerName' => $this->taxpayerName,
            'transactionType' => $this->transactionType,
        ];
    }
}
