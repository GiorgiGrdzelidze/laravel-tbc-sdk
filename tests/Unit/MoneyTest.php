<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;
use GiorgiGrdzelidze\TbcSdk\Support\Amount;
use GiorgiGrdzelidze\TbcSdk\Support\Json;
use GiorgiGrdzelidze\TbcSdk\Support\JsonNumber;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\Money;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\SingleTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Money never passes through float, in either direction.
 */
final class MoneyTest extends TestCase
{
    private string|false $precision = false;

    protected function tearDown(): void
    {
        if ($this->precision !== false) {
            ini_set('serialize_precision', $this->precision);
            ini_set('precision', '14');
        }

        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function responseAmounts(): array
    {
        return [
            'tenth' => ['0.1', '0.1', 10],
            'price' => ['19.99', '19.99', 1999],
            'million' => ['1234567.89', '1234567.89', 123456789],
            'beyond float precision' => ['12345678901234567.89', '12345678901234567.89', 1234567890123456789],
            'negative' => ['-8.90', '-8.90', -890],
            'integer' => ['5000', '5000', 500000],
            'zero with decimals' => ['0.00', '0.00', 0],
            'trailing zero kept' => ['125.50', '125.50', 12550],
            'exponent' => ['1.5E+3', '1500', 150000],
            'small exponent' => ['25e-2', '0.25', 25],
            'negative exponent form' => ['-1.234e2', '-123.4', -12340],
            'big integer' => ['92233720368547758070', '92233720368547758070', -1],
        ];
    }

    #[DataProvider('responseAmounts')]
    public function test_response_amounts_are_read_digit_for_digit_from_the_raw_body(string $literal, string $expected, int $minor): void
    {
        $body = '{"currentBalance": '.$literal.', "availableBalance": '.$literal.', "overdraftLimit": null, "currency": "GEL"}';
        $this->fakeApi([self::BASE.'/bab/v1/accounts/*' => Http::response($body, 200, ['Content-Type' => 'application/json'])]);

        $balance = Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');

        $this->assertSame($expected, $balance->currentBalance);
        $this->assertSame($expected, $balance->availableBalance);

        if ($minor === -1) {
            $this->expectException(TbcInvalidArgumentException::class);
        }
        $this->assertSame($minor, $balance->availableBalanceInMinorUnits());
    }

    public function test_a_movement_amount_and_its_sign_are_exact(): void
    {
        $body = '{"transaction": {"movementId": "1.1", "amount": 12345678901234567.89, "currency": "GEL", "isDebit": true}}';
        $this->fakeApi([self::BASE.'/bab/v1/accounts/movements/*' => Http::response($body)]);

        $movement = Tbc::accounts()->movements()->find('1.1');

        $this->assertSame('12345678901234567.89', $movement->amount);
        $this->assertSame('-12345678901234567.89', $movement->signedAmount());
        $this->assertSame(-1234567890123456789, $movement->signedAmountInMinorUnits());
        $this->assertSame('12345678901234567.89', $movement->raw['amount']);
    }

    public function test_json_decoding_keeps_strings_and_structure_intact(): void
    {
        $data = Json::decodeObject('{"a": "1.50", "b": 1.50, "c": [0.1, 2, -3e1], "d": {"e": "x\"y 1.5"}, "f": true, "g": null, "h": 92233720368547758070}');

        $this->assertSame(['a' => '1.50', 'b' => '1.50', 'c' => ['0.1', 2, '-3e1'], 'd' => ['e' => 'x"y 1.5'], 'f' => true, 'g' => null, 'h' => '92233720368547758070'], $data);
        $this->assertNull(Json::decodeObject('[1]'));
        $this->assertNull(Json::decodeObject('{"a":'));
        $this->assertNull(Json::decodeObject(''));
        $this->assertSame([], Json::decodeObject(" {}\n"));
    }

    public function test_a_long_string_value_does_not_break_decoding(): void
    {
        $long = str_repeat('a\\"b ', 200000);
        $data = Json::decodeObject('{"purpose": "'.$long.'", "amount": 1.25}');

        $this->assertNotNull($data);
        $this->assertSame('1.25', $data['amount']);
    }

    /**
     * @return array<string, array{string|int, string}>
     */
    public static function requestAmounts(): array
    {
        return [
            'tenth' => ['0.1', '0.1'],
            'price' => ['19.99', '19.99'],
            'trailing zero' => ['125.50', '125.50'],
            'million' => ['1234567.89', '1234567.89'],
            'largest' => ['9999999999999.99', '9999999999999.99'],
            'integer' => [100, '100'],
            'integer string' => ['3', '3'],
        ];
    }

    #[DataProvider('requestAmounts')]
    public function test_request_amounts_are_written_exactly_whatever_serialize_precision_is(string|int $amount, string $literal): void
    {
        $this->precision = (string) ini_get('serialize_precision');
        ini_set('serialize_precision', '17');
        ini_set('precision', '17');
        $this->fakeApi([self::BASE.'/bab/v1/transfers/single' => Http::response(['succeeded' => [['position' => 1, 'transferId' => 1]], 'failed' => []], 207)]);

        Tbc::transfers()->single()->import(new SingleTransferOrder(
            debitAccount: new AccountIdentification('GE29TB7777777777777777', 'GEL'),
            transferType: TransferType::ToOwnAccount,
            amount: new Money($amount, 'GEL'),
            description: 'x',
            creditAccount: new AccountIdentification('GE29TB9999999999999999', 'GEL'),
            position: 1,
        ));

        $this->assertStringContainsString('"amount":{"amount":'.$literal.',"currency":"GEL"}', $this->apiRequests()[0]->body());
    }

    /**
     * @return array<string, array{string|int}>
     */
    public static function refusedAmounts(): array
    {
        return [
            'three decimals' => ['10.999'],
            'sub-tetri' => ['0.001'],
            'fourteen integer digits' => ['10000000000000'],
            'leading zero' => ['007'],
            'exponent' => ['1e3'],
            'trailing point' => ['10.'],
            'leading point' => ['.5'],
            'plus sign' => ['+5'],
            'newline after' => ["10\n.5"],
            'negative integer' => [-1],
            'zero' => [0],
        ];
    }

    #[DataProvider('refusedAmounts')]
    public function test_amounts_outside_the_rule_are_refused(string|int $amount): void
    {
        $this->expectException(TbcInvalidArgumentException::class);

        new Money($amount, 'GEL');
    }

    public function test_minor_units_conversions(): void
    {
        $this->assertSame(1, Amount::minorUnits('0.01'));
        $this->assertSame(12550, Amount::minorUnits('125.5'));
        $this->assertSame(12550, Amount::minorUnits('125.500'));
        $this->assertSame(125, Amount::minorUnits('125', 0));
        $this->assertSame(125500, Amount::minorUnits('125.5', 3));
        $this->assertSame(PHP_INT_MAX, Amount::minorUnits('92233720368547758.07'));
        $this->assertSame(PHP_INT_MIN, Amount::minorUnits('-92233720368547758.08'));
        $this->assertSame('125.50', Money::fromMinorUnits(12550, 'GEL')->amount);
        $this->assertSame('0.05', Money::fromMinorUnits(5, 'GEL')->amount);
        $this->assertSame(5, Money::fromMinorUnits(5, 'GEL')->minorUnits());
        $this->assertSame('-0.1', Amount::negate('0.1'));
        $this->assertSame('0.1', Amount::negate('-0.1'));
        $this->assertSame('0.00', Amount::negate('0.00'));
    }

    /**
     * @return array<string, array{\Closure(): mixed}>
     */
    public static function badConversions(): array
    {
        return [
            'too many decimals' => [fn () => Amount::minorUnits('1.005')],
            'overflow' => [fn () => Amount::minorUnits('92233720368547758.08')],
            'not a number' => [fn () => Amount::minorUnits('abc')],
            'zero minor units' => [fn () => Money::fromMinorUnits(0, 'GEL')],
            'json number with a sign' => [fn () => new JsonNumber('+1')],
            'exponent that would fill the memory' => [fn () => Amount::minorUnits('1e2147483647')],
            'negative exponent that would fill the memory' => [fn () => Amount::minorUnits('1e-2147483647')],
            'exponent beyond an int' => [fn () => Amount::minorUnits('1e99999999999999999999')],
            'exponent just over the limit' => [fn () => Amount::negate('1e41')],
            'more digits than the limit' => [fn () => Amount::negate(str_repeat('9', 41))],
            'a megabyte of digits' => [fn () => Amount::minorUnits(str_repeat('1', 1048576))],
            'decimals that would fill the memory' => [fn () => Amount::minorUnits('1', PHP_INT_MAX)],
            'more decimals than an int holds' => [fn () => Amount::minorUnits('1', 19)],
            'negative decimals' => [fn () => Amount::minorUnits('1', -1)],
            'money with an exponent' => [fn () => new Money('1e2147483647', 'GEL')],
            'money of a megabyte of digits' => [fn () => new Money(str_repeat('1', 1048576), 'GEL')],
        ];
    }

    /**
     * @param  \Closure(): mixed  $call
     */
    #[DataProvider('badConversions')]
    public function test_conversions_that_cannot_be_exact_are_refused(\Closure $call): void
    {
        $this->expectException(TbcInvalidArgumentException::class);

        $call();
    }

    public function test_floats_given_to_a_dto_are_written_with_the_fewest_exact_digits(): void
    {
        $this->assertSame('1280.75', Amount::parse(1280.75));
        $this->assertSame('0.30000000000000004', Amount::parse(0.1 + 0.2));
        $this->assertSame('100000000000000000000', Amount::parse(1.0E20));
        $this->assertNull(Amount::parse(INF));
        $this->assertNull(Amount::parse(true));
        $this->assertNull(Amount::parse('1,5'));
    }

    public function test_amounts_are_read_up_to_forty_digits_and_an_exponent_of_forty(): void
    {
        $this->assertSame('1'.str_repeat('0', 40), Amount::parse('1e40'));
        $this->assertSame('1'.str_repeat('0', 40), Amount::parse('1E+040'));
        $this->assertSame('0.'.str_repeat('0', 39).'1', Amount::parse('1e-40'));
        $this->assertSame(str_repeat('9', 40), Amount::parse(str_repeat('9', 40)));
        $this->assertSame(str_repeat('9', 20).'.'.str_repeat('9', 20), Amount::parse(str_repeat('9', 20).'.'.str_repeat('9', 20)));
        $this->assertSame(1, Amount::minorUnits('1e-18', 18));

        $this->assertNull(Amount::parse('1e41'));
        $this->assertNull(Amount::parse('1e-41'));
        $this->assertNull(Amount::parse('1e2147483647'));
        $this->assertNull(Amount::parse('1e-99999999999999999999'));
        $this->assertNull(Amount::parse(str_repeat('9', 41)));
        $this->assertNull(Amount::parse(str_repeat('9', 20).'.'.str_repeat('9', 21)));
        $this->assertNull(Amount::parse(1.0E41));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function oversizedNumbers(): array
    {
        return [
            'huge exponent' => ['1e999999999'],
            'huge negative exponent' => ['1e-999999999'],
            'exponent beyond an int' => ['1E+99999999999999999999'],
            'forty-one digits' => [str_repeat('9', 41)],
            'a megabyte of digits' => [str_repeat('7', 1048576)],
        ];
    }

    #[DataProvider('oversizedNumbers')]
    public function test_an_oversized_number_in_a_response_is_refused_without_being_written_out(string $literal): void
    {
        $this->fakeApi([self::BASE.'/bab/v1/accounts/*' => Http::response('{"currentBalance": '.$literal.', "availableBalance": 1, "currency": "GEL"}')]);
        $before = memory_get_peak_usage();

        try {
            Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');
            $this->fail('expected an unexpected response exception');
        } catch (TbcUnexpectedResponseException $e) {
            $this->assertStringContainsString('currentBalance', $e->getMessage());
            $this->assertLessThan(1000, strlen($e->getMessage()));
        }

        $this->assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    public function test_an_oversized_integer_field_in_a_response_is_refused(): void
    {
        $this->fakeApi([self::BASE.'/bab/v1/transfers/single/*' => Http::response('{"transferId": 1e999999999}')]);

        $this->expectException(TbcUnexpectedResponseException::class);

        Tbc::transfers()->single()->findId('EXT-1');
    }

    public function test_a_refused_amount_is_shown_shortened(): void
    {
        try {
            Amount::minorUnits(str_repeat('1', 5000));
            $this->fail('expected an invalid argument exception');
        } catch (TbcInvalidArgumentException $e) {
            $this->assertLessThan(200, strlen($e->getMessage()));
        }
    }
}
