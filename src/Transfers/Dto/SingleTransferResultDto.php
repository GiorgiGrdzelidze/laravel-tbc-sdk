<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Value;

/**
 * Answer of POST /bab/v1/transfers/single (HTTP 207): orders are accepted or
 * rejected one by one, so a request can partly succeed.
 */
final readonly class SingleTransferResultDto
{
    /**
     * @param  list<SucceededTransferDto>  $succeeded
     * @param  list<FailedTransferDto>  $failed
     */
    public function __construct(
        public array $succeeded,
        public array $failed,
    ) {}

    /**
     * The guide names the list "succeed", the examples "succeeded"; both are read.
     *
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException When an entry is not an object or a succeeded order has no id.
     */
    public static function fromArray(array $data): self
    {
        $context = 'the single transfer import';
        $succeeded = [];
        foreach (Value::array($data['succeeded'] ?? $data['succeed'] ?? null) as $row) {
            $succeeded[] = is_array($row) ? SucceededTransferDto::fromArray($row) : throw Value::missing('succeeded entry', $context);
        }

        $failed = [];
        foreach (Value::array($data['failed'] ?? null) as $row) {
            $failed[] = is_array($row) ? FailedTransferDto::fromArray($row) : throw Value::missing('failed entry', $context);
        }

        return new self($succeeded, $failed);
    }

    /**
     * Whether no order was rejected.
     */
    public function allSucceeded(): bool
    {
        return $this->failed === [];
    }

    /**
     * Whether at least one order was rejected.
     */
    public function hasFailures(): bool
    {
        return $this->failed !== [];
    }

    /**
     * The bank's transfer id for the order sent with this position.
     */
    public function transferIdFor(int $position): ?int
    {
        foreach ($this->succeeded as $result) {
            if ($result->position === $position) {
                return $result->transferId;
            }
        }

        return null;
    }

    /**
     * The rejection reasons for the order sent with this position.
     *
     * @return list<string>|null
     */
    public function errorsFor(int $position): ?array
    {
        foreach ($this->failed as $result) {
            if ($result->position === $position) {
                return $result->errors;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'succeeded' => array_map(static fn (SucceededTransferDto $r): array => $r->toArray(), $this->succeeded),
            'failed' => array_map(static fn (FailedTransferDto $r): array => $r->toArray(), $this->failed),
        ];
    }
}
