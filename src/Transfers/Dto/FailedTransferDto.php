<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Transfers\Dto;

use GiorgiGrdzelidze\TbcSdk\Support\Value;

/**
 * An order of a single transfer import that the bank rejected.
 */
final readonly class FailedTransferDto
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(
        public ?int $position,
        public array $errors,
    ) {}

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $errors = $data['errors'] ?? [];
        $errors = is_array($errors) ? $errors : [$errors];

        return new self(
            position: Value::int($data['position'] ?? null),
            errors: array_values(array_map(
                static fn (mixed $error): string => is_scalar($error) ? (string) $error : (string) json_encode($error),
                array_filter($errors, static fn (mixed $error): bool => $error !== null),
            )),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['position' => $this->position, 'errors' => $this->errors];
    }
}
