<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Value;

/**
 * An order of a single transfer import that passed validation.
 */
final readonly class SucceededTransferDto
{
    public function __construct(
        public ?int $position,
        public int $transferId,
    ) {}

    /**
     * TBC's pages name the id both transferId and id; both are read.
     *
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException When the entry has no transfer id.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            position: Value::int($data['position'] ?? null),
            transferId: Value::int($data['transferId'] ?? $data['id'] ?? null)
                ?? throw Value::missing('transferId', 'the single transfer import for a succeeded order'),
        );
    }

    /**
     * @return array<string, int|null>
     */
    public function toArray(): array
    {
        return ['position' => $this->position, 'transferId' => $this->transferId];
    }
}
