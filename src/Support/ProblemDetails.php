<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Support;

/**
 * RFC 7807 problem details as returned by BIS (application/problem+json).
 */
final readonly class ProblemDetails
{
    /**
     * @param  array<string, list<string>>  $errors  Field-level validation messages.
     * @param  array<mixed>  $raw  The untouched error body.
     */
    public function __construct(
        public ?string $type = null,
        public ?string $title = null,
        public ?int $status = null,
        public ?string $detail = null,
        public ?string $code = null,
        public ?string $traceId = null,
        public array $errors = [],
        public ?string $objectType = null,
        public ?string $objectId = null,
        public ?string $instance = null,
        public array $raw = [],
    ) {}

    /**
     * Whether a decoded body looks like problem details.
     *
     * @param  array<mixed>  $data
     */
    public static function matches(array $data): bool
    {
        foreach (['type', 'title', 'code', 'traceId'] as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $errors = [];
        if (isset($data['errors']) && is_array($data['errors'])) {
            foreach ($data['errors'] as $field => $messages) {
                $list = is_array($messages) ? $messages : [$messages];
                $errors[(string) $field] = array_values(array_map(
                    static fn (mixed $message): string => is_scalar($message) ? (string) $message : (string) json_encode($message),
                    $list,
                ));
            }
        }

        return new self(
            type: self::string($data['type'] ?? null),
            title: self::string($data['title'] ?? null),
            status: isset($data['status']) && is_numeric($data['status']) ? (int) $data['status'] : null,
            detail: self::string($data['detail'] ?? null),
            code: self::string($data['code'] ?? null),
            traceId: self::string($data['traceId'] ?? null),
            errors: $errors,
            objectType: self::string($data['objectType'] ?? null),
            objectId: self::string($data['objectId'] ?? null),
            instance: self::string($data['instance'] ?? null),
            raw: $data,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'title' => $this->title,
            'status' => $this->status,
            'detail' => $this->detail,
            'code' => $this->code,
            'traceId' => $this->traceId,
            'errors' => $this->errors === [] ? null : $this->errors,
            'objectType' => $this->objectType,
            'objectId' => $this->objectId,
            'instance' => $this->instance,
        ];
    }

    private static function string(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }
}
