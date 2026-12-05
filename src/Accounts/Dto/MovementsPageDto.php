<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Dto;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Value;

/**
 * One page of GET /bab/v1/accounts/movements.
 */
final readonly class MovementsPageDto
{
    /**
     * @param  list<MovementDto>  $transactions
     * @param  list<PagerDto>  $pager  TBC sends the pager as an array.
     * @param  int  $total  Number of movements matching the filter, across all pages.
     */
    public function __construct(
        public array $transactions,
        public array $pager,
        public int $total,
    ) {}

    /**
     * @param  array<mixed>  $data
     *
     * @throws TbcUnexpectedResponseException When transactions or total is missing, or a movement is incomplete.
     */
    public static function fromArray(array $data): self
    {
        $context = 'the movements request';
        $total = Value::requiredInt($data, 'total', $context);
        if ($total < 0) {
            throw Value::missing('total', $context);
        }

        $transactions = [];
        foreach (Value::requiredArray($data, 'transactions', $context) as $row) {
            $transactions[] = is_array($row) ? MovementDto::fromArray($row) : throw Value::missing('transactions entry', $context);
        }

        $pager = Value::array($data['pager'] ?? null);
        // Tolerate a single pager object as well as the documented array.
        if (isset($pager['pageIndex']) || isset($pager['pageSize'])) {
            $pager = [$pager];
        }

        return new self(
            transactions: $transactions,
            pager: array_values(array_map(
                static fn (array $row): PagerDto => PagerDto::fromArray($row),
                array_filter($pager, 'is_array'),
            )),
            total: $total,
        );
    }

    /**
     * Index of this page, from the first pager entry.
     */
    public function pageIndex(): ?int
    {
        return isset($this->pager[0]) ? $this->pager[0]->pageIndex : null;
    }

    /**
     * Page size of this page, from the first pager entry.
     */
    public function pageSize(): ?int
    {
        return isset($this->pager[0]) ? $this->pager[0]->pageSize : null;
    }

    /**
     * Number of movements on this page.
     */
    public function count(): int
    {
        return count($this->transactions);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'transactions' => array_map(static fn (MovementDto $m): array => $m->toArray(), $this->transactions),
            'pager' => array_map(static fn (PagerDto $p): array => $p->toArray(), $this->pager),
            'total' => $this->total,
        ];
    }
}
