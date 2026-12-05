<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Accounts\Endpoints;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Generator;
use GiorgiGrdzelidze\TbcSdk\Accounts\Dto\MovementDto;
use GiorgiGrdzelidze\TbcSdk\Accounts\Dto\MovementsPageDto;
use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcMovementListChangedException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Support\Value;

/**
 * GET /bab/v1/accounts/movements and /bab/v1/accounts/movements/{id}.
 *
 * Pages hold at most 700 movements; PageIndex starts at 0. Only the date part of
 * PeriodFrom and PeriodTo is used by TBC.
 */
final class MovementsEndpoint
{
    public const MAX_PAGE_SIZE = 700;

    /** TBC's own time zone, in which LastMovementTimeStamp is read. */
    public const TIMEZONE = 'Asia/Tbilisi';

    public function __construct(
        private readonly HttpClientContract $http,
        private readonly string $baseUrl,
    ) {}

    /**
     * Fetch one page of movements.
     *
     * Without an account all accounts of the integration are returned. An account
     * number needs its currency and the other way round. $lastMovementTimestamp
     * returns the movements created or changed after that moment and cannot be
     * combined with the account or the period.
     *
     * @throws TbcInvalidArgumentException
     */
    public function page(
        ?string $accountNumber = null,
        ?string $currency = null,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null,
        int $pageIndex = 0,
        int $pageSize = self::MAX_PAGE_SIZE,
        ?DateTimeInterface $lastMovementTimestamp = null,
    ): MovementsPageDto {
        $query = $this->query($accountNumber, $currency, $from, $to, $pageIndex, $pageSize, $lastMovementTimestamp);

        return MovementsPageDto::fromArray(
            $this->http->get('accounts', $this->baseUrl.'/bab/v1/accounts/movements', $query),
        );
    }

    /**
     * Yield every movement matching the filter, loading pages one by one until
     * `total` different movements were received, a page comes back empty, or a
     * page brings nothing new.
     *
     * A movement that shows up on two pages, because the list moved between
     * requests, is yielded once. When that happened and the pages end before
     * `total` different movements were received, a movement may have been
     * skipped, and TbcMovementListChangedException is thrown after the last one.
     *
     * @return Generator<int, MovementDto>
     *
     * @throws TbcInvalidArgumentException
     * @throws TbcMovementListChangedException
     */
    public function stream(
        ?string $accountNumber = null,
        ?string $currency = null,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $to = null,
        int $pageSize = self::MAX_PAGE_SIZE,
        ?DateTimeInterface $lastMovementTimestamp = null,
    ): Generator {
        // Validate before the first page so a wrong call fails on its first iteration step.
        $this->query($accountNumber, $currency, $from, $to, 0, $pageSize, $lastMovementTimestamp);

        $pageIndex = 0;
        $seen = [];
        $repeated = false;

        do {
            $page = $this->page($accountNumber, $currency, $from, $to, $pageIndex, $pageSize, $lastMovementTimestamp);
            $added = 0;

            foreach ($page->transactions as $movement) {
                if (isset($seen[$movement->movementId])) {
                    $repeated = true;

                    continue;
                }
                $seen[$movement->movementId] = true;
                $added++;

                yield $movement;
            }

            $pageIndex++;
        } while ($added > 0 && count($seen) < $page->total);

        if ($repeated && count($seen) < $page->total) {
            throw new TbcMovementListChangedException(count($seen), $page->total);
        }
    }

    /**
     * Fetch one movement by its movementId, e.g. "018745219864.1".
     *
     * @throws TbcInvalidArgumentException
     * @throws TbcUnexpectedResponseException
     */
    public function find(string $movementId): MovementDto
    {
        $movementId = trim($movementId);
        if ($movementId === '') {
            throw new TbcInvalidArgumentException('The movement id is empty.');
        }

        $data = $this->http->get('accounts', $this->baseUrl.'/bab/v1/accounts/movements/'.rawurlencode($movementId));

        return MovementDto::fromArray(Value::requiredArray($data, 'transaction', 'the movement request'));
    }

    /**
     * The query in the order TBC's documentation writes it.
     *
     * @return array<string, scalar>
     *
     * @throws TbcInvalidArgumentException
     */
    private function query(
        ?string $accountNumber,
        ?string $currency,
        ?DateTimeInterface $from,
        ?DateTimeInterface $to,
        int $pageIndex,
        int $pageSize,
        ?DateTimeInterface $lastMovementTimestamp,
    ): array {
        $accountNumber = $accountNumber !== null && trim($accountNumber) !== '' ? trim($accountNumber) : null;
        $currency = $currency !== null && trim($currency) !== '' ? trim($currency) : null;

        if (($accountNumber === null) !== ($currency === null)) {
            throw new TbcInvalidArgumentException('AccountNumber and AccountCurrencyCode must be given together.');
        }

        if ($lastMovementTimestamp !== null && ($accountNumber !== null || $from !== null || $to !== null)) {
            throw new TbcInvalidArgumentException('LastMovementTimeStamp cannot be combined with the account or the period.');
        }

        if ($pageIndex < 0) {
            throw new TbcInvalidArgumentException("PageIndex starts at 0, got {$pageIndex}.");
        }

        if ($pageSize < 1 || $pageSize > self::MAX_PAGE_SIZE) {
            throw new TbcInvalidArgumentException('PageSize must be between 1 and '.self::MAX_PAGE_SIZE.", got {$pageSize}.");
        }

        if ($from !== null && $to !== null && $from->format('Y-m-d') > $to->format('Y-m-d')) {
            throw new TbcInvalidArgumentException('PeriodFrom is after PeriodTo.');
        }

        $query = [];
        if ($accountNumber !== null && $currency !== null) {
            $query['AccountNumber'] = $accountNumber;
            $query['AccountCurrencyCode'] = $currency;
        }
        if ($from !== null) {
            $query['PeriodFrom'] = $from->format('Y-m-d');
        }
        if ($to !== null) {
            $query['PeriodTo'] = $to->format('Y-m-d');
        }
        if ($lastMovementTimestamp !== null) {
            $query['LastMovementTimeStamp'] = self::timestamp($lastMovementTimestamp);
        }
        $query['PageIndex'] = $pageIndex;
        $query['PageSize'] = $pageSize;

        return $query;
    }

    /**
     * The moment in Tbilisi time as 2026-06-09T15:23:12.000, or the date alone at midnight.
     */
    public static function timestamp(DateTimeInterface $moment): string
    {
        $local = DateTimeImmutable::createFromInterface($moment)->setTimezone(new DateTimeZone(self::TIMEZONE));

        return $local->format('H:i:s.v') === '00:00:00.000' ? $local->format('Y-m-d') : $local->format('Y-m-d\TH:i:s.v');
    }
}
