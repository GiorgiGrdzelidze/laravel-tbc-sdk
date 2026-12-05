<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use Carbon\CarbonImmutable;
use GiorgiGrdzelidze\TbcSdk\Accounts\Dto\MovementDto;
use GiorgiGrdzelidze\TbcSdk\Accounts\Endpoints\MovementsEndpoint;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcIncorrectInputException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcMovementListChangedException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcMovementNotFoundException;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

final class MovementsTest extends TestCase
{
    private const URL = self::BASE.'/bab/v1/accounts/movements';

    private function endpoint(): MovementsEndpoint
    {
        return Tbc::accounts()->movements();
    }

    /**
     * Serve pages from a fixed list of movements, honouring PageIndex and PageSize.
     *
     * @param  int|null  $reportedTotal  Total to report, when it should differ from the list.
     */
    private function servePages(int $count, ?int $reportedTotal = null): void
    {
        $all = $this->movements($count);
        $this->fakeApi([self::URL.'*' => function (Request $request) use ($all, $count, $reportedTotal) {
            $query = $this->queryOf($request);
            $size = (int) $query['PageSize'];
            $index = (int) $query['PageIndex'];

            return Http::response($this->movementsPage(
                array_slice($all, $index * $size, $size),
                $reportedTotal ?? $count,
                $index,
                $size,
            ));
        }]);
    }

    /**
     * @return list<int>
     */
    private function requestedPages(): array
    {
        return array_map(fn (Request $r): int => (int) $this->queryOf($r)['PageIndex'], $this->apiRequests());
    }

    public function test_page_sends_the_documented_query(): void
    {
        $this->fakeApi([self::URL.'*' => Http::response($this->fixture('accounts/movements_guide'))]);

        $page = $this->endpoint()->page(
            'GE29TB1234567890123456',
            'GEL',
            CarbonImmutable::parse('2026-04-01 13:45:00', 'Asia/Tbilisi'),
            CarbonImmutable::parse('2026-04-30 23:59:59', 'Asia/Tbilisi'),
            pageIndex: 1,
            pageSize: 700,
        );

        $request = $this->apiRequests()[0];
        $this->assertSame('GET', $request->method());
        $this->assertStringStartsWith(self::URL.'?', $request->url());
        $this->assertSame([
            'AccountNumber' => 'GE29TB1234567890123456',
            'AccountCurrencyCode' => 'GEL',
            'PeriodFrom' => '2026-04-01',
            'PeriodTo' => '2026-04-30',
            'PageIndex' => '1',
            'PageSize' => '700',
        ], $this->queryOf($request));

        $this->assertSame(1500, $page->total);
        $this->assertSame(1, $page->count());
        $this->assertSame(0, $page->pageIndex());
        $this->assertSame(700, $page->pageSize());
    }

    public function test_sandbox_scenario_1_query_is_reproduced(): void
    {
        $this->fakeApi([self::URL.'*' => Http::response($this->movementsPage($this->movements(11), 11, 0, 100))]);

        $page = $this->endpoint()->page(
            'GE48TB7873440574631292',
            'GEL',
            CarbonImmutable::parse('2026-06-01'),
            CarbonImmutable::parse('2026-06-30'),
            0,
            100,
        );

        $this->assertSame(
            self::URL.'?AccountNumber=GE48TB7873440574631292&AccountCurrencyCode=GEL&PeriodFrom=2026-06-01&PeriodTo=2026-06-30&PageIndex=0&PageSize=100',
            $this->apiRequests()[0]->url(),
        );
        $this->assertSame(11, $page->count());
    }

    public function test_period_only_and_no_filter_queries(): void
    {
        $this->fakeApi([self::URL.'*' => Http::response($this->fixture('accounts/movements_empty'))]);

        $this->endpoint()->page(from: CarbonImmutable::parse('2026-02-01'), to: CarbonImmutable::parse('2026-06-30'), pageSize: 20);
        $this->endpoint()->page(pageSize: 100);

        $requests = $this->apiRequests();
        $this->assertSame(['PeriodFrom' => '2026-02-01', 'PeriodTo' => '2026-06-30', 'PageIndex' => '0', 'PageSize' => '20'], $this->queryOf($requests[0]));
        $this->assertSame(['PageIndex' => '0', 'PageSize' => '100'], $this->queryOf($requests[1]));
    }

    public function test_empty_result_of_sandbox_scenario_10(): void
    {
        $this->fakeApi([self::URL.'*' => Http::response($this->fixture('accounts/movements_empty'))]);

        $page = $this->endpoint()->page(from: CarbonImmutable::parse('2025-01-01'), to: CarbonImmutable::parse('2025-01-31'), pageSize: 100);

        $this->assertSame([], $page->transactions);
        $this->assertSame(0, $page->total);
        $this->assertSame(0, $page->pageIndex());
        $this->assertSame(100, $page->pageSize());
    }

    public function test_pager_is_read_as_an_array_and_a_bare_object_is_tolerated(): void
    {
        $this->fakeApi([self::URL.'*' => Http::sequence()
            ->push(['transactions' => [], 'pager' => [['pageIndex' => 2, 'pageSize' => 20], ['pageIndex' => 3, 'pageSize' => 20]], 'total' => 35])
            ->push(['transactions' => [], 'pager' => ['pageIndex' => 4, 'pageSize' => 50], 'total' => 0])
            ->push(['transactions' => [], 'total' => 0])]);

        $array = $this->endpoint()->page(pageIndex: 2, pageSize: 20);
        $this->assertCount(2, $array->pager);
        $this->assertSame(2, $array->pageIndex());
        $this->assertSame(20, $array->pageSize());

        $object = $this->endpoint()->page();
        $this->assertCount(1, $object->pager);
        $this->assertSame(4, $object->pageIndex());

        $missing = $this->endpoint()->page();
        $this->assertSame([], $missing->pager);
        $this->assertNull($missing->pageIndex());
        $this->assertNull($missing->pageSize());
    }

    public function test_stream_reproduces_sandbox_scenario_3_paging(): void
    {
        // 35 movements, PageSize 20: page 0 has 20, page 1 has 15, page 2 is not needed.
        $this->servePages(35);

        $ids = array_map(
            static fn (MovementDto $m): string => $m->movementId,
            iterator_to_array($this->endpoint()->stream(from: CarbonImmutable::parse('2026-02-01'), to: CarbonImmutable::parse('2026-06-30'), pageSize: 20), false),
        );

        $this->assertCount(35, $ids);
        $this->assertSame(35, count(array_unique($ids)));
        $this->assertSame([0, 1], $this->requestedPages());
    }

    public function test_stream_with_exactly_one_full_page_makes_one_request(): void
    {
        $this->servePages(700);

        $this->assertCount(700, iterator_to_array($this->endpoint()->stream(), false));
        $this->assertSame([0], $this->requestedPages());
    }

    public function test_stream_with_exactly_two_full_pages_makes_two_requests(): void
    {
        $this->servePages(1400);

        $this->assertCount(1400, iterator_to_array($this->endpoint()->stream(), false));
        $this->assertSame([0, 1], $this->requestedPages());
    }

    public function test_stream_one_over_a_page_reads_a_last_page_of_one(): void
    {
        $this->servePages(701);

        $movements = iterator_to_array($this->endpoint()->stream(), false);

        $this->assertCount(701, $movements);
        $this->assertSame('000000000700.1', $movements[700]->movementId);
        $this->assertSame([0, 1], $this->requestedPages());
    }

    public function test_stream_of_the_documented_total_1500_reads_three_pages(): void
    {
        $this->servePages(1500);

        $this->assertCount(1500, iterator_to_array($this->endpoint()->stream(), false));
        $this->assertSame([0, 1, 2], $this->requestedPages());
    }

    public function test_stream_with_total_zero_makes_one_request(): void
    {
        $this->servePages(0);

        $this->assertSame([], iterator_to_array($this->endpoint()->stream(), false));
        $this->assertSame([0], $this->requestedPages());
    }

    public function test_stream_stops_on_an_empty_page_before_the_total(): void
    {
        // The bank reports more than it serves, e.g. movements removed meanwhile.
        $this->servePages(25, reportedTotal: 60);

        $this->assertCount(25, iterator_to_array($this->endpoint()->stream(pageSize: 10), false));
        $this->assertSame([0, 1, 2, 3], $this->requestedPages());
    }

    public function test_stream_keeps_the_filter_on_every_page(): void
    {
        $this->servePages(3);

        iterator_to_array($this->endpoint()->stream(
            'GE48TB7873440574631292',
            'USD',
            CarbonImmutable::parse('2026-06-01'),
            CarbonImmutable::parse('2026-06-30'),
            pageSize: 2,
        ), false);

        foreach ($this->apiRequests() as $index => $request) {
            $this->assertSame([
                'AccountNumber' => 'GE48TB7873440574631292',
                'AccountCurrencyCode' => 'USD',
                'PeriodFrom' => '2026-06-01',
                'PeriodTo' => '2026-06-30',
                'PageIndex' => (string) $index,
                'PageSize' => '2',
            ], $this->queryOf($request));
        }
        $this->assertCount(2, $this->apiRequests());
    }

    public function test_stream_is_lazy(): void
    {
        $this->servePages(1400);

        foreach ($this->endpoint()->stream() as $movement) {
            break;
        }

        $this->assertSame([0], $this->requestedPages());
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_are_refused_before_sending(callable $call, string $message): void
    {
        Http::fake();

        try {
            $result = $call($this->endpoint());
            if ($result instanceof \Generator) {
                $result->current();
            }
            $this->fail('expected an invalid argument exception');
        } catch (TbcInvalidArgumentException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{callable, string}>
     */
    public static function invalidFilters(): array
    {
        return [
            'account without currency' => [fn (MovementsEndpoint $e) => $e->page(accountNumber: 'GE29TB1234567890123456'), 'must be given together'],
            'currency without account' => [fn (MovementsEndpoint $e) => $e->page(currency: 'GEL'), 'must be given together'],
            'page size 0' => [fn (MovementsEndpoint $e) => $e->page(pageSize: 0), 'PageSize must be between 1 and 700'],
            'page size 701' => [fn (MovementsEndpoint $e) => $e->page(pageSize: 701), 'PageSize must be between 1 and 700'],
            'negative page index' => [fn (MovementsEndpoint $e) => $e->page(pageIndex: -1), 'PageIndex starts at 0'],
            'from after to' => [fn (MovementsEndpoint $e) => $e->page(from: CarbonImmutable::parse('2026-05-02'), to: CarbonImmutable::parse('2026-05-01')), 'PeriodFrom is after PeriodTo'],
            'stream page size' => [fn (MovementsEndpoint $e) => $e->stream(pageSize: 1000), 'PageSize must be between 1 and 700'],
            'stream account without currency' => [fn (MovementsEndpoint $e) => $e->stream(accountNumber: 'GE29', currency: ' '), 'must be given together'],
            'blank movement id' => [fn (MovementsEndpoint $e) => $e->find('  '), 'The movement id is empty.'],
        ];
    }

    public function test_same_day_period_is_allowed(): void
    {
        $this->fakeApi([self::URL.'*' => Http::response($this->fixture('accounts/movements_empty'))]);

        $this->endpoint()->page(from: CarbonImmutable::parse('2026-05-01 18:00'), to: CarbonImmutable::parse('2026-05-01 09:00'));

        $this->assertCount(1, $this->apiRequests());
    }

    public function test_find_reads_the_transaction_envelope(): void
    {
        $this->fakeApi([self::URL.'/018745219864.1' => Http::response($this->fixture('accounts/movement_by_id'))]);

        $movement = $this->endpoint()->find('018745219864.1');

        $this->assertSame(self::URL.'/018745219864.1', $this->apiRequests()[0]->url());
        $this->assertSame('018745219864.1', $movement->movementId);
        $this->assertSame('1280.75', $movement->amount);
        $this->assertTrue($movement->isDebit);
        $this->assertSame('Test Company LLC', $movement->customerAccountInfo->accountName);
        $this->assertSame('204567891', $movement->partnerAccountInfo->taxCode);
    }

    public function test_find_encodes_the_id(): void
    {
        $this->fakeApi([self::URL.'/*' => Http::response($this->fixture('accounts/movement_by_id'))]);

        $this->endpoint()->find('a/b c');

        $this->assertSame(self::URL.'/a%2Fb%20c', $this->apiRequests()[0]->url());
    }

    public function test_find_of_an_unknown_id_throws_movement_not_found(): void
    {
        $this->fakeApi([self::URL.'/4567' => Http::response($this->fixture('errors/movement_not_found'), 404)]);

        try {
            $this->endpoint()->find('4567');
            $this->fail('expected a movement not found exception');
        } catch (TbcMovementNotFoundException $e) {
            $this->assertSame(404, $e->status);
            $this->assertSame('Movement: 4567 not found', $e->problem->detail);
        }
    }

    public function test_bank_validation_error_on_page_size(): void
    {
        $this->fakeApi([self::URL.'*' => Http::response($this->fixture('errors/incorrect_input'), 400)]);

        try {
            $this->endpoint()->page();
            $this->fail('expected an incorrect input exception');
        } catch (TbcIncorrectInputException $e) {
            $this->assertSame(['PageSize' => ['PageSize must be between 0 and 700.']], $e->errors());
        }
    }

    public function test_stream_yields_a_movement_that_moved_onto_the_next_page_once(): void
    {
        $this->fakeApi([self::URL.'*' => Http::sequence()
            ->push($this->movementsPage($this->movements(3), 5, 0, 3))
            ->push($this->movementsPage($this->movements(3, 2), 5, 1, 3))]);

        $ids = array_map(static fn (MovementDto $m): string => $m->movementId, iterator_to_array($this->endpoint()->stream(pageSize: 3), false));

        $this->assertSame(['000000000000.1', '000000000001.1', '000000000002.1', '000000000003.1', '000000000004.1'], $ids);
        $this->assertSame([0, 1], $this->requestedPages());
    }

    public function test_stream_keeps_reading_when_the_list_shifted_and_ends_only_with_every_movement(): void
    {
        // A movement landed at the head after page 0, so page 1 repeats one row and the last row moves to page 2.
        $this->fakeApi([self::URL.'*' => Http::sequence()
            ->push($this->movementsPage($this->movements(2, 0), 4, 0, 2))
            ->push($this->movementsPage($this->movements(2, 1), 4, 1, 2))
            ->push($this->movementsPage($this->movements(1, 3), 4, 2, 2))]);

        $ids = array_map(static fn (MovementDto $m): string => $m->movementId, iterator_to_array($this->endpoint()->stream(pageSize: 2), false));

        $this->assertSame(['000000000000.1', '000000000001.1', '000000000002.1', '000000000003.1'], $ids);
        $this->assertSame([0, 1, 2], $this->requestedPages());
    }

    public function test_stream_says_the_list_changed_when_a_repeated_movement_leaves_it_short_of_the_total(): void
    {
        $this->fakeApi([self::URL.'*' => Http::sequence()
            ->push($this->movementsPage($this->movements(2, 0), 4, 0, 2))
            ->push($this->movementsPage($this->movements(2, 1), 4, 1, 2))
            ->push($this->movementsPage([], 4, 2, 2))]);

        $ids = [];
        try {
            foreach ($this->endpoint()->stream(pageSize: 2) as $movement) {
                $ids[] = $movement->movementId;
            }
            $this->fail('expected a list changed exception');
        } catch (TbcMovementListChangedException $e) {
            $this->assertSame(3, $e->received);
            $this->assertSame(4, $e->total);
            $this->assertStringContainsString('changed while it was read', $e->getMessage());
        }

        $this->assertSame(['000000000000.1', '000000000001.1', '000000000002.1'], $ids);
        $this->assertSame([0, 1, 2], $this->requestedPages());
    }

    public function test_stream_stops_at_once_when_the_bank_repeats_the_same_page(): void
    {
        $this->fakeApi([self::URL.'*' => Http::response($this->movementsPage($this->movements(2), 1000000, 0, 2))]);

        $ids = [];
        try {
            foreach ($this->endpoint()->stream(pageSize: 2) as $movement) {
                $ids[] = $movement->movementId;
            }
            $this->fail('expected a list changed exception');
        } catch (TbcMovementListChangedException $e) {
            $this->assertSame(2, $e->received);
            $this->assertSame(1000000, $e->total);
        }

        $this->assertSame(['000000000000.1', '000000000001.1'], $ids);
        $this->assertSame([0, 1], $this->requestedPages());
    }

    public function test_stream_follows_a_total_that_grows_while_it_reads(): void
    {
        $this->fakeApi([self::URL.'*' => Http::sequence()
            ->push($this->movementsPage($this->movements(2, 0), 3, 0, 2))
            ->push($this->movementsPage($this->movements(2, 2), 5, 1, 2))
            ->push($this->movementsPage($this->movements(1, 4), 5, 2, 2))]);

        $this->assertCount(5, iterator_to_array($this->endpoint()->stream(pageSize: 2), false));
        $this->assertSame([0, 1, 2], $this->requestedPages());
    }

    public function test_stream_does_not_count_a_repeated_movement_towards_the_total(): void
    {
        // Counting the repeat would reach the total of 5 after page 1 and drop the last row.
        $this->fakeApi([self::URL.'*' => Http::sequence()
            ->push($this->movementsPage($this->movements(3, 0), 5, 0, 3))
            ->push($this->movementsPage($this->movements(2, 2), 5, 1, 3))
            ->push($this->movementsPage($this->movements(1, 4), 5, 2, 3))]);

        $this->assertCount(5, iterator_to_array($this->endpoint()->stream(pageSize: 3), false));
        $this->assertSame([0, 1, 2], $this->requestedPages());
    }
}
