<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use Carbon\CarbonImmutable;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcHttpException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcSdkException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A successful answer is used only when it is a JSON object with every field the
 * result needs; nothing is guessed in place of a missing value.
 */
final class ResponseIntegrityTest extends TestCase
{
    private const IBAN = 'GE48TB7873440574631292';

    /**
     * @return array<string, array{string|array<mixed>, int}>
     */
    public static function unusableBodies(): array
    {
        return [
            'maintenance page' => ['<html><body>Maintenance</body></html>', 200],
            'empty body' => ['', 200],
            'plain text' => ['OK', 200],
            'JSON list' => ['[1,2]', 200],
            'JSON string' => ['"ok"', 200],
            'broken JSON' => ['{"currentBalance": 5', 200],
            'no content' => ['', 204],
        ];
    }

    #[DataProvider('unusableBodies')]
    public function test_a_balance_is_never_made_up_from_a_body_that_is_not_a_json_object(string $body, int $status): void
    {
        $this->fakeApi([self::BASE.'/bab/v1/accounts/*' => Http::response($body, $status, ['Content-Type' => 'text/html'])]);

        $this->expectException(TbcUnexpectedResponseException::class);

        Tbc::accounts()->balance()->get(self::IBAN, 'GEL');
    }

    public function test_movements_from_a_maintenance_page_are_an_error_not_an_empty_list(): void
    {
        $this->fakeApi([self::BASE.'/bab/v1/accounts/movements*' => Http::response('<html>proxy</html>', 200)]);

        $this->expectException(TbcUnexpectedResponseException::class);

        iterator_to_array(Tbc::accounts()->movements()->stream(from: CarbonImmutable::parse('2026-06-01'), to: CarbonImmutable::parse('2026-06-30')), false);
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function missingFields(): array
    {
        $movement = ['movementId' => '018745219864.1', 'amount' => 5, 'currency' => 'GEL', 'isDebit' => true];
        $without = static function (string $field) use ($movement): array {
            unset($movement[$field]);

            return $movement;
        };

        return [
            'balance without availableBalance' => ['balance', ['currentBalance' => 5000, 'currency' => 'GEL'], 'availableBalance'],
            'balance without currentBalance' => ['balance', ['availableBalance' => 5000, 'currency' => 'GEL'], 'currentBalance'],
            'balance with a text amount' => ['balance', ['currentBalance' => 'n/a', 'availableBalance' => 1, 'currency' => 'GEL'], 'currentBalance'],
            'balance with a text overdraft' => ['balance', ['currentBalance' => 1, 'availableBalance' => 1, 'overdraftLimit' => 'none'], 'overdraftLimit'],
            'statement without closingBalance' => ['statement', ['openingBalance' => 0, 'creditSum' => 1, 'debitSum' => 1], 'closingBalance'],
            'statement without sums' => ['statement', ['openingBalance' => 0, 'closingBalance' => 1], 'creditSum'],
            'page without total' => ['page', ['transactions' => [], 'pager' => []], 'total'],
            'page with a negative total' => ['page', ['transactions' => [], 'total' => -1], 'total'],
            'page without transactions' => ['page', ['total' => 3], 'transactions'],
            'page with a junk row' => ['page', ['transactions' => ['junk'], 'total' => 1], 'transactions entry'],
            'movement without amount' => ['page', ['transactions' => [$without('amount')], 'total' => 1], 'amount'],
            'movement without isDebit' => ['page', ['transactions' => [$without('isDebit')], 'total' => 1], 'isDebit'],
            'movement with a text isDebit' => ['page', ['transactions' => [['isDebit' => 'maybe'] + $movement], 'total' => 1], 'isDebit'],
            'movement without movementId' => ['page', ['transactions' => [$without('movementId')], 'total' => 1], 'movementId'],
            'movement without currency' => ['page', ['transactions' => [$without('currency')], 'total' => 1], 'currency'],
            'find without the transaction envelope' => ['find', $movement, 'transaction'],
            'find with an incomplete movement' => ['find', ['transaction' => $without('isDebit')], 'isDebit'],
            'pager entry without pageSize' => ['page', ['transactions' => [], 'pager' => [['pageIndex' => 0]], 'total' => 0], 'pageSize'],
            'status without status' => ['status', ['singleTransferData' => ['transferId' => 1]], 'status'],
            'status with a text transfer id' => ['status', ['status' => 'Finished', 'singleTransferData' => ['transferId' => 'abc']], 'transferId'],
            'batch status with a junk entry' => ['batchStatus', ['status' => 'Finished', 'batchTransferData' => ['junk']], 'batchTransferData entry'],
            'transfer id lookup without transferId' => ['findId', ['id' => 1], 'transferId'],
            'batch id lookup without batchId' => ['findBatchId', ['id' => 1], 'batchId'],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('missingFields')]
    public function test_a_missing_or_unreadable_required_field_is_an_error(string $call, array $body, string $field): void
    {
        $this->fakeApi([self::BASE.'/*' => Http::response($body)]);

        try {
            match ($call) {
                'balance' => Tbc::accounts()->balance()->get(self::IBAN, 'GEL'),
                'statement' => Tbc::accounts()->statement()->get(self::IBAN, 'GEL', CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-01-31')),
                'page' => Tbc::accounts()->movements()->page(),
                'find' => Tbc::accounts()->movements()->find('018745219864.1'),
                'status' => Tbc::transfers()->single()->status(1),
                'batchStatus' => Tbc::transfers()->batch()->status(1),
                'findId' => Tbc::transfers()->single()->findId('A-1'),
                'findBatchId' => Tbc::transfers()->batch()->findId('B-1'),
                default => $this->fail("unknown call {$call}"),
            };
            $this->fail('expected an unexpected response exception');
        } catch (TbcUnexpectedResponseException $e) {
            $this->assertStringContainsString("without a valid {$field}", $e->getMessage());
        }
    }

    public function test_optional_fields_may_be_null_or_absent(): void
    {
        $this->fakeApi([self::BASE.'/bab/v1/accounts/*' => Http::response(['currentBalance' => 1, 'availableBalance' => 2])]);

        $balance = Tbc::accounts()->balance()->get(self::IBAN, 'GEL');

        $this->assertNull($balance->overdraftLimit);
        $this->assertSame('GEL', $balance->currency);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function redirects(): array
    {
        return ['not modified' => [304], '302 without Location' => [302], '301 with Location' => [301]];
    }

    #[DataProvider('redirects')]
    public function test_a_3xx_answer_is_an_sdk_exception_not_a_type_error(int $status): void
    {
        $headers = $status === 301 ? ['Location' => 'https://elsewhere.example.com/'] : [];
        $this->fakeApi([self::BASE.'/bab/v1/accounts/*' => Http::response('', $status, $headers)]);

        try {
            Tbc::accounts()->balance()->get(self::IBAN, 'GEL');
            $this->fail('expected an HTTP exception');
        } catch (TbcHttpException $e) {
            $this->assertSame($status, $e->status);
        }

        $this->assertCount(1, $this->apiRequests(), 'a redirect is neither followed nor retried');
    }

    public function test_an_app_wide_json_throw_flag_never_leaks_a_json_exception(): void
    {
        $this->throwOnJsonErrorsAppWide();
        $this->fakeApi([
            self::TOKEN_URL => Http::sequence()->push('<html>Bad gateway</html>', 502)->push($this->tokenResponse()),
            self::BASE.'/bab/v1/accounts/*' => Http::sequence()
                ->push('<html>502 Bad Gateway</html>', 502)
                ->push('<html>maintenance</html>', 200),
        ]);

        foreach (['token error', 'API error', 'API success'] as $case) {
            try {
                Tbc::accounts()->balance()->get(self::IBAN, 'GEL');
                $this->fail('expected an SDK exception for the '.$case);
            } catch (\Throwable $e) {
                $this->assertInstanceOf(TbcSdkException::class, $e, $case.': '.$e::class);
            }
        }
    }
}
