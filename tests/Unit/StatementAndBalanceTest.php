<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use Carbon\CarbonImmutable;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidAccountException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

final class StatementAndBalanceTest extends TestCase
{
    public function test_statement_sends_all_four_parameters_and_maps_the_guide_example(): void
    {
        $this->fakeApi([self::BASE.'/bab/v1/accounts/statements*' => Http::response($this->rawFixture('accounts/statement'))]);

        $statement = Tbc::accounts()->statement()->get(
            'GE12TB7189885380696572',
            'GEL',
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-06-01'),
        );

        $this->assertSame(
            self::BASE.'/bab/v1/accounts/statements?AccountNumber=GE12TB7189885380696572&AccountCurrencyCode=GEL&PeriodFrom=2026-01-01&PeriodTo=2026-06-01',
            $this->apiRequests()[0]->url(),
        );
        $this->assertSame('2026-01-01T00:00:00', $statement->openingDate);
        $this->assertSame('0', $statement->openingBalance);
        $this->assertSame('2026-06-01T00:00:00', $statement->closingDate);
        $this->assertSame('-8.90', $statement->closingBalance);
        $this->assertSame(-890, $statement->closingBalanceInMinorUnits());
        $this->assertSame('10172.6', $statement->creditSum);
        $this->assertSame(1017260, $statement->creditSumInMinorUnits());
        $this->assertSame('10181.50', $statement->debitSum);
        $this->assertSame(1018150, $statement->debitSumInMinorUnits());
        $this->assertSame(0, $statement->openingBalanceInMinorUnits());
        $this->assertSame('GEL', $statement->currency);
        $this->assertSame('GE12TB7189885380696572', $statement->accountNumber);
    }

    public function test_statement_reference_example_with_offsets(): void
    {
        $this->fakeApi([self::BASE.'/bab/v1/accounts/statements*' => Http::response($this->rawFixture('accounts/statement_reference'))]);

        $statement = Tbc::accounts()->statement()->get('GE29TB1234567890123456', 'GEL', CarbonImmutable::parse('2026-04-01'), CarbonImmutable::parse('2026-04-22'));

        $this->assertSame('2026-04-01T00:00:00+04:00', $statement->openingDate);
        $this->assertSame(175010, $statement->closingBalanceInMinorUnits());
    }

    #[DataProvider('badStatementArguments')]
    public function test_statement_arguments_are_checked(string $account, string $currency, string $from, string $to, string $message): void
    {
        Http::fake();

        $this->expectException(TbcInvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        try {
            Tbc::accounts()->statement()->get($account, $currency, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
        } finally {
            Http::assertNothingSent();
        }
    }

    /**
     * @return array<string, array{string, string, string, string, string}>
     */
    public static function badStatementArguments(): array
    {
        return [
            'no account' => [' ', 'GEL', '2026-01-01', '2026-01-31', 'are required'],
            'no currency' => ['GE29TB1234567890123456', '', '2026-01-01', '2026-01-31', 'are required'],
            'reversed period' => ['GE29TB1234567890123456', 'GEL', '2026-02-01', '2026-01-31', 'PeriodFrom is after PeriodTo'],
        ];
    }

    /**
     * Sandbox "Get Account Balance" scenarios 1 to 3.
     *
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function sandboxBalances(): array
    {
        return [
            'standard account' => ['GEL', ['currentBalance' => 50000, 'availableBalance' => 50000, 'overdraftLimit' => null, 'currency' => 'GEL']],
            'overdraft' => ['USD', ['currentBalance' => 40000, 'availableBalance' => 140000, 'overdraftLimit' => 100000, 'currency' => 'USD']],
            'blocked funds' => ['EUR', ['currentBalance' => 50000, 'availableBalance' => 42000, 'overdraftLimit' => null, 'currency' => 'EUR']],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('sandboxBalances')]
    public function test_balance_sandbox_scenarios(string $currency, array $body): void
    {
        $url = self::BASE.'/bab/v1/accounts/GE48TB7873440574631292/balances/'.$currency;
        $this->fakeApi([$url => Http::response($body)]);

        $balance = Tbc::accounts()->balance()->get('GE48TB7873440574631292', $currency);

        $this->assertSame($url, $this->apiRequests()[0]->url());
        $this->assertSame('GE48TB7873440574631292', $balance->accountNumber);
        $this->assertSame($currency, $balance->currency);
        $this->assertSame((string) $body['currentBalance'], $balance->currentBalance);
        $this->assertSame((string) $body['availableBalance'], $balance->availableBalance);
        $this->assertSame($body['overdraftLimit'] === null ? null : (string) $body['overdraftLimit'], $balance->overdraftLimit);
        $this->assertSame($body['availableBalance'] * 100, $balance->availableBalanceInMinorUnits());
        $this->assertSame($body['overdraftLimit'] === null ? null : $body['overdraftLimit'] * 100, $balance->overdraftLimitInMinorUnits());
    }

    public function test_balance_guide_example(): void
    {
        $this->fakeApi([self::BASE.'/bab/v1/accounts/*' => Http::response($this->rawFixture('accounts/balance'))]);

        $balance = Tbc::accounts()->balance()->get(' GE48TB7873440574631292 ', 'GEL');

        $this->assertSame('1702.3', $balance->availableBalance);
        $this->assertSame(170230, $balance->availableBalanceInMinorUnits());
        $this->assertSame(500000, $balance->currentBalanceInMinorUnits());
        $this->assertSame([
            'accountNumber' => 'GE48TB7873440574631292',
            'currency' => 'GEL',
            'currentBalance' => '5000',
            'availableBalance' => '1702.3',
            'overdraftLimit' => null,
        ], $balance->toArray());
    }

    public function test_balance_of_an_unknown_account(): void
    {
        $this->fakeApi([self::BASE.'/bab/v1/accounts/*' => Http::response($this->fixture('errors/invalid_account'), 400)]);

        try {
            Tbc::accounts()->balance()->get('GE29TB1234567890123456', 'GEL');
            $this->fail('expected an invalid account exception');
        } catch (TbcInvalidAccountException $e) {
            $this->assertSame('INVALID_ACCOUNT', $e->title());
            $this->assertSame('DomainError', $e->errorCode());
        }
    }

    public function test_balance_arguments_are_checked(): void
    {
        Http::fake();

        $this->expectException(TbcInvalidArgumentException::class);

        try {
            Tbc::accounts()->balance()->get('GE29TB1234567890123456', ' ');
        } finally {
            Http::assertNothingSent();
        }
    }
}
