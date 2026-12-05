<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use Carbon\CarbonImmutable;
use GiorgiGrdzelidze\TbcSdk\Accounts\Endpoints\MovementsEndpoint;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The sandbox answers only the requests TBC lists, so every documented accounts
 * scenario is rebuilt with the SDK and compared with the documented URL as text.
 */
final class SandboxScenarioUrlsTest extends TestCase
{
    private const IBAN = 'GE48TB7873440574631292';

    /**
     * "Test Scenarios - Accounts", each documented path and query exactly as written there.
     *
     * @return array<string, array{\Closure(): mixed, string}>
     */
    public static function scenarios(): array
    {
        $date = static fn (string $date): CarbonImmutable => CarbonImmutable::parse($date, MovementsEndpoint::TIMEZONE);
        $movements = static fn () => Tbc::accounts()->movements();

        return [
            'movements 1, GEL June 2026' => [
                fn () => $movements()->page(self::IBAN, 'GEL', $date('2026-06-01'), $date('2026-06-30'), 0, 100),
                '/bab/v1/accounts/movements?AccountNumber=GE48TB7873440574631292&AccountCurrencyCode=GEL&PeriodFrom=2026-06-01&PeriodTo=2026-06-30&PageIndex=0&PageSize=100',
            ],
            'movements 2, USD June 2026' => [
                fn () => $movements()->page(self::IBAN, 'USD', $date('2026-06-01'), $date('2026-06-30'), 0, 100),
                '/bab/v1/accounts/movements?AccountNumber=GE48TB7873440574631292&AccountCurrencyCode=USD&PeriodFrom=2026-06-01&PeriodTo=2026-06-30&PageIndex=0&PageSize=100',
            ],
            'movements 3, paging, page 0' => [
                fn () => $movements()->page(from: $date('2026-02-01'), to: $date('2026-06-30'), pageIndex: 0, pageSize: 20),
                '/bab/v1/accounts/movements?PeriodFrom=2026-02-01&PeriodTo=2026-06-30&PageIndex=0&PageSize=20',
            ],
            'movements 3, paging, page 2' => [
                fn () => $movements()->page(from: $date('2026-02-01'), to: $date('2026-06-30'), pageIndex: 2, pageSize: 20),
                '/bab/v1/accounts/movements?PeriodFrom=2026-02-01&PeriodTo=2026-06-30&PageIndex=2&PageSize=20',
            ],
            'movements 4, by period' => [
                fn () => $movements()->page(from: $date('2026-02-01'), to: $date('2026-06-30'), pageSize: 100),
                '/bab/v1/accounts/movements?PeriodFrom=2026-02-01&PeriodTo=2026-06-30&PageIndex=0&PageSize=100',
            ],
            'movements 5, without period' => [
                fn () => $movements()->page(pageSize: 100),
                '/bab/v1/accounts/movements?PageIndex=0&PageSize=100',
            ],
            'movements 7, one by id' => [
                fn () => $movements()->find('018383341565.1'),
                '/bab/v1/accounts/movements/018383341565.1',
            ],
            'movements 8, debit' => [
                fn () => $movements()->find('018716808825.1'),
                '/bab/v1/accounts/movements/018716808825.1',
            ],
            'movements 8, credit' => [
                fn () => $movements()->find('018716808825.2'),
                '/bab/v1/accounts/movements/018716808825.2',
            ],
            'movements 9, LastMovementTimeStamp' => [
                fn () => $movements()->page(pageSize: 100, lastMovementTimestamp: $date('2026-06-09')),
                '/bab/v1/accounts/movements?LastMovementTimeStamp=2026-06-09&PageIndex=0&PageSize=100',
            ],
            'movements 10, empty' => [
                fn () => $movements()->page(from: $date('2025-01-01'), to: $date('2025-01-31'), pageSize: 100),
                '/bab/v1/accounts/movements?PeriodFrom=2025-01-01&PeriodTo=2025-01-31&PageIndex=0&PageSize=100',
            ],
            'movements 11, 403' => [
                fn () => $movements()->page(from: $date('2024-01-01'), to: $date('2024-01-31'), pageSize: 100),
                '/bab/v1/accounts/movements?PeriodFrom=2024-01-01&PeriodTo=2024-01-31&PageIndex=0&PageSize=100',
            ],
            'movements 12, 500' => [
                fn () => $movements()->page(from: $date('2024-02-01'), to: $date('2024-03-31'), pageSize: 100),
                '/bab/v1/accounts/movements?PeriodFrom=2024-02-01&PeriodTo=2024-03-31&PageIndex=0&PageSize=100',
            ],
            'statement 1, GEL' => [
                fn () => Tbc::accounts()->statement()->get(self::IBAN, 'GEL', $date('2025-01-01'), $date('2025-03-01')),
                '/bab/v1/accounts/statements?AccountNumber=GE48TB7873440574631292&AccountCurrencyCode=GEL&PeriodFrom=2025-01-01&PeriodTo=2025-03-01',
            ],
            'statement 2, USD' => [
                fn () => Tbc::accounts()->statement()->get(self::IBAN, 'USD', $date('2025-01-01'), $date('2025-03-01')),
                '/bab/v1/accounts/statements?AccountNumber=GE48TB7873440574631292&AccountCurrencyCode=USD&PeriodFrom=2025-01-01&PeriodTo=2025-03-01',
            ],
            'balance 1, GEL' => [fn () => Tbc::accounts()->balance()->get(self::IBAN, 'GEL'), '/bab/v1/accounts/GE48TB7873440574631292/balances/GEL'],
            'balance 2, USD overdraft' => [fn () => Tbc::accounts()->balance()->get(self::IBAN, 'USD'), '/bab/v1/accounts/GE48TB7873440574631292/balances/USD'],
            'balance 3, EUR blocked' => [fn () => Tbc::accounts()->balance()->get(self::IBAN, 'EUR'), '/bab/v1/accounts/GE48TB7873440574631292/balances/EUR'],
        ];
    }

    /**
     * @param  \Closure(): mixed  $call
     */
    #[DataProvider('scenarios')]
    public function test_documented_scenario_url_is_sent_exactly(\Closure $call, string $documented): void
    {
        $this->fakeApi([self::BASE.'/*' => function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                str_contains($path, '/balances/') => Http::response(['currentBalance' => 1, 'availableBalance' => 1, 'currency' => 'GEL']),
                str_contains($path, '/statements') => Http::response(['openingBalance' => 0, 'closingBalance' => 0, 'creditSum' => 0, 'debitSum' => 0]),
                str_contains($path, '/movements/') => Http::response(['transaction' => ['movementId' => '1.1', 'amount' => 1, 'currency' => 'GEL', 'isDebit' => true]]),
                default => Http::response(['transactions' => [], 'pager' => [], 'total' => 0]),
            };
        }]);

        $call();

        $this->assertSame(self::BASE.$documented, $this->apiRequests()[0]->url());
    }

    public function test_stream_sends_last_movement_timestamp_on_every_page(): void
    {
        $this->fakeApi([self::BASE.'/bab/v1/accounts/movements*' => Http::sequence()
            ->push(['transactions' => $this->movements(2), 'total' => 3])
            ->push(['transactions' => $this->movements(1, 2), 'total' => 3])]);

        $since = CarbonImmutable::parse('2026-06-09 15:23:12.5', MovementsEndpoint::TIMEZONE);
        $movements = iterator_to_array(Tbc::accounts()->movements()->stream(pageSize: 2, lastMovementTimestamp: $since), false);

        $this->assertCount(3, $movements);
        $urls = array_map(static fn ($r): string => $r->url(), $this->apiRequests());
        $this->assertSame([
            self::BASE.'/bab/v1/accounts/movements?LastMovementTimeStamp=2026-06-09T15%3A23%3A12.500&PageIndex=0&PageSize=2',
            self::BASE.'/bab/v1/accounts/movements?LastMovementTimeStamp=2026-06-09T15%3A23%3A12.500&PageIndex=1&PageSize=2',
        ], $urls);
    }

    public function test_last_movement_timestamp_is_written_in_tbilisi_time(): void
    {
        $this->assertSame('2026-06-09T15:23:12.000', MovementsEndpoint::timestamp(CarbonImmutable::parse('2026-06-09 11:23:12', 'UTC')));
        $this->assertSame('2026-06-09', MovementsEndpoint::timestamp(CarbonImmutable::parse('2026-06-08 20:00:00', 'UTC')));
        $this->assertSame('2026-06-09', MovementsEndpoint::timestamp(new \DateTimeImmutable('2026-06-09 00:00:00', new \DateTimeZone('Asia/Tbilisi'))));
    }

    /**
     * @return array<string, array{\Closure(MovementsEndpoint): mixed}>
     */
    public static function combinations(): array
    {
        $since = CarbonImmutable::parse('2026-06-09', MovementsEndpoint::TIMEZONE);

        return [
            'with an account' => [fn (MovementsEndpoint $e) => $e->page(self::IBAN, 'GEL', lastMovementTimestamp: $since)],
            'with a period start' => [fn (MovementsEndpoint $e) => $e->page(from: $since, lastMovementTimestamp: $since)],
            'with a period end' => [fn (MovementsEndpoint $e) => $e->stream(to: $since, lastMovementTimestamp: $since)->current()],
        ];
    }

    /**
     * @param  \Closure(MovementsEndpoint): mixed  $call
     */
    #[DataProvider('combinations')]
    public function test_last_movement_timestamp_cannot_be_combined_with_other_filters(\Closure $call): void
    {
        Http::fake();

        try {
            $call(Tbc::accounts()->movements());
            $this->fail('expected an invalid argument exception');
        } catch (TbcInvalidArgumentException $e) {
            $this->assertStringContainsString('LastMovementTimeStamp cannot be combined', $e->getMessage());
        }

        Http::assertNothingSent();
    }
}
