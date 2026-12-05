<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Dto;

use GiorgiGrdzelidze\TbcSdk\Support\Value;

/**
 * The client's own account on a movement.
 */
final readonly class CustomerAccountInfoDto
{
    public function __construct(
        public ?string $accountName = null,
        public ?string $accountIban = null,
    ) {}

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            accountName: Value::string($data['accountName'] ?? null),
            accountIban: Value::string($data['accountIban'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'accountName' => $this->accountName,
            'accountIban' => $this->accountIban,
        ];
    }
}
