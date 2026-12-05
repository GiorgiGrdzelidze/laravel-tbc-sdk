<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Support\Json;
use GiorgiGrdzelidze\TbcSdk\Support\JsonNumber;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransfer;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\Money;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\SingleTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\ChargeDetails;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType;
use PHPUnit\Framework\Attributes\DataProvider;

final class TransferOrderValidationTest extends TestCase
{
    private static function account(string $currency = 'GEL'): AccountIdentification
    {
        return new AccountIdentification('GE29TB7777777777777777', $currency);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private static function single(array $overrides = []): SingleTransferOrder
    {
        return new SingleTransferOrder(...array_merge([
            'debitAccount' => self::account(),
            'transferType' => TransferType::WithinBank,
            'amount' => new Money('10', 'GEL'),
            'description' => 'Payment',
            'creditAccount' => new AccountIdentification('GE29TB9999999999999999', 'GEL'),
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private static function batchOrder(array $overrides = []): BatchTransferOrder
    {
        return new BatchTransferOrder(...array_merge([
            'transferType' => TransferType::WithinBank,
            'amount' => new Money('10', 'GEL'),
            'description' => 'Payment',
            'creditAccount' => new AccountIdentification('GE29TB9999999999999999', 'GEL'),
        ], $overrides));
    }

    /**
     * Hides the element type, as an untyped caller would.
     *
     * @param  array<int, mixed>  $items
     * @return array<int, mixed>
     */
    private static function untyped(array $items): array
    {
        return $items;
    }

    private function assertRefused(callable $build, string $message): void
    {
        try {
            $build();
            $this->fail('expected an invalid argument exception');
        } catch (TbcInvalidArgumentException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            $this->assertNotEmpty($e->errors);
        }
    }

    /**
     * @return array<string, array{callable, string}>
     */
    public static function invalidValues(): array
    {
        return [
            'zero amount' => [fn () => new Money('0', 'GEL'), 'must be greater than 0'],
            'zero amount with decimals' => [fn () => new Money('0.00', 'GEL'), 'must be greater than 0'],
            'negative amount' => [fn () => new Money(-5, 'GEL'), 'at most 13 digits before the point and 2 after it'],
            'text amount' => [fn () => new Money('ten', 'GEL'), 'at most 13 digits before the point and 2 after it'],
            'comma amount' => [fn () => new Money('10,50', 'GEL'), 'at most 13 digits before the point and 2 after it'],
            'lower case currency' => [fn () => new Money('1', 'gel'), 'three-letter ISO code'],
            'long currency' => [fn () => new Money('1', 'GELL'), 'three-letter ISO code'],
            'blank account' => [fn () => new AccountIdentification(' ', 'GEL'), 'accountNumber is required'],
            'account with space' => [fn () => new AccountIdentification('GE29 TB77', 'GEL'), 'must not contain spaces'],
            'account currency' => [fn () => new AccountIdentification('GE29TB7777777777777777', 'Lari'), 'three-letter ISO code'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_values_are_refused(callable $build, string $message): void
    {
        $this->assertRefused($build, $message);
    }

    public function test_money_keeps_decimal_strings_and_sends_numbers(): void
    {
        $this->assertSame('{"amount":125.50,"currency":"GEL"}', Json::encode((new Money('125.50', 'GEL'))->toArray()));
        $this->assertSame('{"amount":100,"currency":"GEL"}', Json::encode((new Money(100, 'GEL'))->toArray()));
        $this->assertSame('{"amount":3.45,"currency":"GEL"}', Json::encode((new Money('3.45', 'GEL'))->toArray()));
        $this->assertSame('125.50', (new Money(' 125.50 ', ' GEL '))->amount);
        $this->assertSame(12550, (new Money('125.50', 'GEL'))->minorUnits());
    }

    /**
     * Rules shared by single and batch orders.
     *
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function orderRules(): array
    {
        $gel = fn (string $amount = '1') => new Money($amount, 'GEL');

        return [
            'blank description' => [['description' => '   '], 'description is required'],
            'description 141 chars' => [['description' => str_repeat('a', 141)], 'longer than 140'],
            'additional description 211 chars' => [['additionalDescription' => str_repeat('ა', 211)], 'longer than 210'],
            'position zero' => [['position' => 0], 'position must be greater than 0'],
            'negative document number' => [['documentNumber' => -1], 'documentNumber must not be negative'],
            'credit account required' => [['creditAccount' => null], 'creditAccount is required for TransferWithinBank'],
            'treasury in USD' => [['transferType' => TransferType::Treasury, 'creditAccount' => null, 'amount' => new Money('1', 'USD'), 'treasuryCode' => '101001000'], 'must be in GEL'],
            'treasury code missing' => [['transferType' => TransferType::Treasury, 'creditAccount' => null, 'amount' => $gel()], 'treasuryCode must be exactly 9 digits'],
            'treasury code 8 digits' => [['transferType' => TransferType::Treasury, 'creditAccount' => null, 'amount' => $gel(), 'treasuryCode' => '10100100'], 'treasuryCode must be exactly 9 digits'],
            'treasury code letters' => [['transferType' => TransferType::Treasury, 'creditAccount' => null, 'amount' => $gel(), 'treasuryCode' => '10100100A'], 'treasuryCode must be exactly 9 digits'],
            'treasury with credit account' => [['transferType' => TransferType::Treasury, 'amount' => $gel(), 'treasuryCode' => '101001000'], 'creditAccount is not used for a TreasuryTransfer'],
            'foreign without charge details' => [['transferType' => TransferType::ToOtherBankForeignCurrency, 'beneficiaryName' => 'N', 'beneficiaryAddress' => 'A', 'beneficiaryBankCode' => 'B'], 'chargeDetails (SHA or OUR) is required'],
            'foreign without beneficiary name' => [['transferType' => TransferType::ToOtherBankForeignCurrency, 'chargeDetails' => ChargeDetails::Sha, 'beneficiaryAddress' => 'A', 'beneficiaryBankCode' => 'B'], 'beneficiaryName is required'],
            'foreign without beneficiary address' => [['transferType' => TransferType::ToOtherBankForeignCurrency, 'chargeDetails' => ChargeDetails::Our, 'beneficiaryName' => 'N', 'beneficiaryBankCode' => 'B'], 'beneficiaryAddress is required'],
            'foreign without bank code' => [['transferType' => TransferType::ToOtherBankForeignCurrency, 'chargeDetails' => ChargeDetails::Sha, 'beneficiaryName' => 'N', 'beneficiaryAddress' => 'A', 'beneficiaryBankCode' => ' '], 'beneficiaryBankCode is required'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('orderRules')]
    public function test_single_order_rules(array $overrides, string $message): void
    {
        $this->assertRefused(fn () => self::single($overrides), $message);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('orderRules')]
    public function test_batch_order_rules(array $overrides, string $message): void
    {
        $this->assertRefused(fn () => self::batchOrder($overrides), $message);
    }

    public function test_limits_are_inclusive(): void
    {
        $order = self::single(['description' => str_repeat('a', 140), 'additionalDescription' => str_repeat('ბ', 210), 'position' => 1, 'documentNumber' => 0]);

        $this->assertSame(140, mb_strlen($order->description));
    }

    public function test_all_broken_rules_are_reported_together(): void
    {
        try {
            self::single(['description' => ' ', 'creditAccount' => null, 'position' => -1]);
            $this->fail('expected an invalid argument exception');
        } catch (TbcInvalidArgumentException $e) {
            $this->assertCount(3, $e->errors);
        }
    }

    public function test_blank_external_id_is_refused(): void
    {
        $this->assertRefused(fn () => self::single(['transferExternalId' => ' ']), 'transferExternalId must be 1 to 64 letters');
    }

    public function test_rules_on_which_the_docs_disagree_are_left_to_the_bank(): void
    {
        // The API reference marks these required, the sandbox scenarios succeed without them.
        $within = self::single();
        $treasury = self::single([
            'transferType' => TransferType::Treasury,
            'creditAccount' => null,
            'amount' => new Money('1', 'GEL'),
            'treasuryCode' => '101001000',
        ]);

        $this->assertArrayNotHasKey('beneficiaryName', $within->toArray());
        $this->assertArrayNotHasKey('taxpayerCode', $treasury->toArray());
    }

    public function test_single_order_array_leaves_out_empty_fields(): void
    {
        $this->assertEquals([
            'transferType' => 'TransferWithinBank',
            'debitAccount' => ['accountNumber' => 'GE29TB7777777777777777', 'accountCurrencyCode' => 'GEL'],
            'creditAccount' => ['accountNumber' => 'GE29TB9999999999999999', 'accountCurrencyCode' => 'GEL'],
            'amount' => ['amount' => new JsonNumber('10'), 'currency' => 'GEL'],
            'description' => 'Payment',
        ], self::single()->toArray());
        $this->assertSame(
            '{"transferType":"TransferWithinBank","debitAccount":{"accountNumber":"GE29TB7777777777777777","accountCurrencyCode":"GEL"},'
            .'"creditAccount":{"accountNumber":"GE29TB9999999999999999","accountCurrencyCode":"GEL"},"amount":{"amount":10,"currency":"GEL"},"description":"Payment"}',
            Json::encode(self::single()->toArray()),
        );
    }

    public function test_batch_order_has_no_debit_account_or_external_id(): void
    {
        $array = self::batchOrder(['position' => 1])->toArray();

        $this->assertArrayNotHasKey('debitAccount', $array);
        $this->assertArrayNotHasKey('transferExternalId', $array);
        $this->assertSame(1, $array['position']);
    }

    /**
     * @return array<string, array{callable, string}>
     */
    public static function batchRules(): array
    {
        $order = fn (array $o = []) => self::batchOrder($o);

        return [
            'empty' => [fn () => new BatchTransfer(self::account(), []), 'transferOrders must not be empty'],
            'over 1000' => [fn () => new BatchTransfer(self::account(), array_fill(0, 1001, $order())), 'at most 1000 are allowed'],
            'positions partly given' => [fn () => new BatchTransfer(self::account(), [$order(['position' => 1]), $order()]), 'must be given for all'],
            'positions repeated' => [fn () => new BatchTransfer(self::account(), [$order(['position' => 1]), $order(['position' => 1])]), 'position must be unique'],
            'blank external id' => [fn () => new BatchTransfer(self::account(), [$order()], ' '), 'batchTransferExternalId must be 1 to 64 letters'],
            'wrong order class' => [fn () => new BatchTransfer(self::account(), self::untyped([self::single()])), 'must be a BatchTransferOrder'],
        ];
    }

    #[DataProvider('batchRules')]
    public function test_batch_rules(callable $build, string $message): void
    {
        $this->assertRefused($build, $message);
    }

    public function test_batch_of_exactly_1000_orders_is_accepted(): void
    {
        $orders = [];
        for ($i = 1; $i <= 1000; $i++) {
            $orders[] = self::batchOrder(['position' => $i]);
        }

        $batch = new BatchTransfer(self::account(), $orders, 'B-1', 'Salaries');

        $this->assertCount(1000, $batch->toArray()['transferOrders']);
        $this->assertSame('B-1', $batch->toArray()['batchTransferExternalId']);
        $this->assertArrayNotHasKey('validateReceiverIdentifier', $batch->toArray());
    }

    public function test_enum_values_match_the_documented_strings(): void
    {
        $this->assertSame(
            ['TransferToOwnAccount', 'TransferWithinBank', 'TransferToOtherBankNationalCurrency', 'TransferToOtherBankForeignCurrency', 'TreasuryTransfer'],
            array_map(static fn (TransferType $t): string => $t->value, TransferType::cases()),
        );
        $this->assertSame(['SHA', 'OUR'], array_map(static fn (ChargeDetails $c): string => $c->value, ChargeDetails::cases()));
    }
}
