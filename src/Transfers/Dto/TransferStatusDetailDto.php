<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Value;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\SingleTransferStatus;

/**
 * Status of one transfer order.
 *
 * TBC types transferId as a string here and as an integer everywhere else, with
 * numeric examples throughout; it is read as an integer.
 */
final readonly class TransferStatusDetailDto
{
    public function __construct(
        public ?int $position,
        public ?int $transferId,
        public ?string $transferStatus,
        public ?string $errorDetailEn,
        public ?string $errorDetailGe,
        public ?string $failureReasonEn,
        public ?string $failureReasonGe,
    ) {}

    /**
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException When transferId is present but not an integer.
     */
    public static function fromArray(array $data): self
    {
        $transferId = $data['transferId'] ?? null;

        return new self(
            position: Value::int($data['position'] ?? null),
            transferId: $transferId === null || $transferId === '' ? null
                : (Value::int($transferId) ?? throw Value::missing('transferId', 'the transfer status')),
            transferStatus: Value::string($data['transferStatus'] ?? null),
            errorDetailEn: self::text($data['errorDetailEN'] ?? $data['errorDetailEn'] ?? null),
            errorDetailGe: self::text($data['errorDetailGE'] ?? $data['errorDetailGe'] ?? null),
            failureReasonEn: self::text($data['failureReasonEn'] ?? $data['failureReasonEN'] ?? null),
            failureReasonGe: self::text($data['failureReasonGe'] ?? $data['failureReasonGE'] ?? null),
        );
    }

    /**
     * The status as a documented single transfer status, when it is one.
     */
    public function status(): ?SingleTransferStatus
    {
        return $this->transferStatus === null ? null : SingleTransferStatus::tryFrom($this->transferStatus);
    }

    /**
     * Whether TBC gave any error or failure text.
     */
    public function hasError(): bool
    {
        return $this->errorDetailEn !== null || $this->errorDetailGe !== null
            || $this->failureReasonEn !== null || $this->failureReasonGe !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'position' => $this->position,
            'transferId' => $this->transferId,
            'transferStatus' => $this->transferStatus,
            'errorDetailEN' => $this->errorDetailEn,
            'errorDetailGE' => $this->errorDetailGe,
            'failureReasonEn' => $this->failureReasonEn,
            'failureReasonGe' => $this->failureReasonGe,
        ];
    }

    // TBC sends "" for an absent text; it is kept as null.
    private static function text(mixed $value): ?string
    {
        $value = Value::string($value);

        return $value === null || trim($value) === '' ? null : $value;
    }
}
