<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Value;

/**
 * One entry of the movements response's pager array.
 */
final readonly class PagerDto
{
    public function __construct(
        public int $pageIndex,
        public int $pageSize,
    ) {}

    /**
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException
     */
    public static function fromArray(array $data): self
    {
        return new self(
            pageIndex: Value::requiredInt($data, 'pageIndex', 'the movements pager'),
            pageSize: Value::requiredInt($data, 'pageSize', 'the movements pager'),
        );
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return ['pageIndex' => $this->pageIndex, 'pageSize' => $this->pageSize];
    }
}
