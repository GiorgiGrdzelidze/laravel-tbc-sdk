<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConnectionException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcDuplicatedTransferException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcNotFoundException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcTransferOutcomeUnknownException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\Money;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\SingleTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\ChargeDetails;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\SingleTransferStatus;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

final class SingleTransfersTest extends TestCase
{
    private const URL = self::BASE.'/bab/v1/transfers/single';

    private const SANDBOX_DEBIT = 'GE29TB7777777777777777';

    private const SANDBOX_CREDIT = 'GE29TB9999999999999999';

    /**
     * The orders of the sandbox "Test Scenarios - Transfers" pages, built with the SDK.
     *
     * @return array<string, array{string, callable(): list<SingleTransferOrder>, list<int>}>
     */
    public static function sandboxScenarios(): array
    {
        $gel = fn (string $number = self::SANDBOX_DEBIT) => new AccountIdentification($number, 'GEL');

        return [
            'scenario 1, own account' => ['scenario1_own_account', fn () => [new SingleTransferOrder(
                debitAccount: $gel(),
                transferType: TransferType::ToOwnAccount,
                amount: new Money('3.45', 'GEL'),
                description: 'Own account transfer',
                creditAccount: $gel(self::SANDBOX_CREDIT),
                position: 1,
                documentNumber: 10001,
                additionalDescription: 'Test transfer',
                transferExternalId: '12345',
            )], [19827]],
            'scenario 2, within bank' => ['scenario2_within_bank', fn () => [new SingleTransferOrder(
                debitAccount: $gel(),
                transferType: TransferType::WithinBank,
                amount: new Money('3.45', 'GEL'),
                description: 'Transfer Within Bank',
                creditAccount: $gel(self::SANDBOX_CREDIT),
                position: 1,
                documentNumber: 10001,
                additionalDescription: 'Test transfer',
                transferExternalId: '12345',
            )], [19806]],
            'scenario 3, treasury' => ['scenario3_treasury', fn () => [new SingleTransferOrder(
                debitAccount: $gel(),
                transferType: TransferType::Treasury,
                amount: new Money(1, 'GEL'),
                description: 'Treasury payment',
                position: 1,
                documentNumber: 10001,
                additionalDescription: 'Test treasury transfer',
                treasuryCode: '101001000',
                transferExternalId: '12345',
            )], [19808]],
            'scenario 4, treasury with taxpayer' => ['scenario4_treasury_taxpayer', fn () => [new SingleTransferOrder(
                debitAccount: $gel(),
                transferType: TransferType::Treasury,
                amount: new Money(1, 'GEL'),
                description: 'Treasury payment',
                position: 1,
                documentNumber: 10001,
                additionalDescription: 'Test treasury transfer',
                taxpayerCode: '123456789',
                taxpayerName: 'Name Surname',
                treasuryCode: '101001000',
                transferExternalId: '12345',
            )], [19811]],
            'scenario 5, other bank in GEL' => ['scenario5_other_bank_national', fn () => [new SingleTransferOrder(
                debitAccount: $gel(),
                transferType: TransferType::ToOtherBankNationalCurrency,
                amount: new Money(100, 'GEL'),
                description: 'National currency transfer',
                creditAccount: $gel('GE90BG0000000589021505'),
                position: 1,
                documentNumber: 10002,
                additionalDescription: 'Test transfer to other bank',
                beneficiaryName: 'Test Beneficiary',
                beneficiaryTaxCode: '12345678901',
                transferExternalId: '12345',
            )], [19801]],
            'scenario 6, other bank in EUR' => ['scenario6_other_bank_foreign', fn () => [new SingleTransferOrder(
                debitAccount: new AccountIdentification(self::SANDBOX_DEBIT, 'EUR'),
                transferType: TransferType::ToOtherBankForeignCurrency,
                amount: new Money(1, 'EUR'),
                description: 'Test transfer',
                creditAccount: new AccountIdentification('CZ6508000000192000145399', 'EUR'),
                position: 1,
                documentNumber: 0,
                additionalDescription: 'Postman test',
                beneficiaryName: 'Beneficiary Name',
                beneficiaryAddress: 'Beneficiary Address',
                beneficiaryBankCode: '0800',
                beneficiaryBankName: 'Czech Bank',
                chargeDetails: ChargeDetails::Sha,
                transferExternalId: '12345',
                intermediaryBankCode: 'string',
                intermediaryBankName: 'string',
            )], [19802]],
            'scenario 7, three orders' => ['scenario7_multiple', fn () => [
                new SingleTransferOrder(
                    debitAccount: $gel(),
                    transferType: TransferType::WithinBank,
                    amount: new Money(10, 'GEL'),
                    description: 'Transfer Within Bank',
                    creditAccount: $gel(self::SANDBOX_CREDIT),
                    position: 1,
                    documentNumber: 10001,
                    additionalDescription: 'Test transfer',
                    transferExternalId: '269011',
                ),
                new SingleTransferOrder(
                    debitAccount: $gel(),
                    transferType: TransferType::ToOwnAccount,
                    amount: new Money(20, 'GEL'),
                    description: 'Transfer To Own Account',
                    creditAccount: $gel(self::SANDBOX_CREDIT),
                    position: 2,
                    documentNumber: 10001,
                    additionalDescription: 'Test transfer',
                    transferExternalId: '606905',
                ),
                new SingleTransferOrder(
                    debitAccount: $gel(),
                    transferType: TransferType::ToOtherBankNationalCurrency,
                    amount: new Money(30, 'GEL'),
                    description: 'National currency transfer',
                    creditAccount: $gel(self::SANDBOX_CREDIT),
                    position: 3,
                    documentNumber: 10002,
                    additionalDescription: 'Test transfer to other bank',
                    beneficiaryName: 'Test Beneficiary',
                    beneficiaryTaxCode: '12345678901',
                    transferExternalId: '209511',
                ),
            ], [19802, 19803, 19804, 19805]],
        ];
    }

    /**
     * @param  callable(): list<SingleTransferOrder>  $orders
     * @param  list<int>  $transferIds
     */
    #[DataProvider('sandboxScenarios')]
    public function test_sandbox_scenario_request_and_response(string $fixture, callable $orders, array $transferIds): void
    {
        $this->fakeApi([self::URL => Http::response($this->fixture('transfers/'.$fixture.'_response'), 207)]);

        $result = Tbc::transfers()->single()->import($orders());

        $request = $this->apiRequests()[0];
        $this->assertSame('POST', $request->method());
        $this->assertSame(self::URL, $request->url());
        $this->assertEquals($this->fixture('transfers/'.$fixture.'_request'), json_decode($request->body(), true));

        $this->assertTrue($result->allSucceeded());
        $this->assertSame($transferIds, array_map(static fn ($r): int => $r->transferId, $result->succeeded));
        $this->assertSame($transferIds[0], $result->transferIdFor(1));
        $this->assertCount(1, $this->tokenRequests());
        $this->assertSame('bab_transfers', $this->tokenRequests()[0]->data()['scope']);
    }

    public function test_a_single_order_can_be_passed_without_an_array(): void
    {
        $this->fakeApi([self::URL => Http::response($this->fixture('transfers/scenario2_within_bank_response'), 207)]);

        $order = self::sandboxScenarios()['scenario 2, within bank'][1]()[0];
        Tbc::transfers()->single()->import($order);

        $this->assertCount(1, json_decode($this->apiRequests()[0]->body(), true)['singleTransferOrders']);
    }

    public function test_partial_success_of_the_reference_example(): void
    {
        // The API reference names the id "id" instead of "transferId".
        $this->fakeApi([self::URL => Http::response($this->fixture('transfers/single_import_reference_response'), 207)]);

        $orders = self::sandboxScenarios()['scenario 7, three orders'][1]();
        $result = Tbc::transfers()->single()->import([$orders[0], $orders[1]]);

        $this->assertFalse($result->allSucceeded());
        $this->assertTrue($result->hasFailures());
        $this->assertSame(184729, $result->transferIdFor(1));
        $this->assertNull($result->transferIdFor(2));
        $this->assertSame(["'Amount' must not be empty."], $result->errorsFor(2));
        $this->assertNull($result->errorsFor(1));
        $this->assertSame([
            'succeeded' => [['position' => 1, 'transferId' => 184729]],
            'failed' => [['position' => 2, 'errors' => ["'Amount' must not be empty."]]],
        ], $result->toArray());
    }

    public function test_succeed_key_and_string_errors_are_read(): void
    {
        $this->fakeApi([self::URL => Http::response(['succeed' => [['position' => 1, 'transferId' => 5]], 'failed' => [['position' => 2, 'errors' => 'Bad account']]], 207)]);

        $orders = self::sandboxScenarios()['scenario 7, three orders'][1]();
        $result = Tbc::transfers()->single()->import([$orders[0], $orders[1]]);

        $this->assertSame(5, $result->transferIdFor(1));
        $this->assertSame(['Bad account'], $result->errorsFor(2));
    }

    /**
     * @return array<string, array{callable(): mixed, string}>
     */
    public static function invalidRequests(): array
    {
        $order = fn (array $o = []) => new SingleTransferOrder(...array_merge([
            'debitAccount' => new AccountIdentification(self::SANDBOX_DEBIT, 'GEL'),
            'transferType' => TransferType::ToOwnAccount,
            'amount' => new Money(1, 'GEL'),
            'description' => 'x',
            'creditAccount' => new AccountIdentification(self::SANDBOX_CREDIT, 'GEL'),
        ], $o));

        return [
            'empty' => [fn () => [], 'singleTransferOrders must not be empty'],
            'eleven orders' => [fn () => array_fill(0, 11, $order()), 'at most 10 are allowed'],
            'repeated external id' => [fn () => [$order(['transferExternalId' => 'A']), $order(['transferExternalId' => 'A'])], 'transferExternalId must be unique'],
            'partial positions' => [fn () => [$order(['position' => 1]), $order()], 'must be given for all'],
            'repeated positions' => [fn () => [$order(['position' => 2]), $order(['position' => 2])], 'position must be unique'],
            'not an order' => [fn () => [['transferType' => 'TransferToOwnAccount']], 'must be a SingleTransferOrder'],
        ];
    }

    /**
     * @param  callable(): mixed  $orders
     */
    #[DataProvider('invalidRequests')]
    public function test_invalid_requests_are_refused_before_sending(callable $orders, string $message): void
    {
        Http::fake();

        try {
            Tbc::transfers()->single()->import($orders());
            $this->fail('expected an invalid argument exception');
        } catch (TbcInvalidArgumentException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_ten_orders_are_accepted(): void
    {
        $this->fakeApi([self::URL => Http::response([
            'succeeded' => array_map(static fn (int $i): array => ['position' => $i, 'transferId' => 1000 + $i], range(1, 10)),
            'failed' => [],
        ], 207)]);
        $orders = [];
        for ($i = 1; $i <= 10; $i++) {
            $orders[] = new SingleTransferOrder(
                debitAccount: new AccountIdentification(self::SANDBOX_DEBIT, 'GEL'),
                transferType: TransferType::ToOwnAccount,
                amount: new Money($i, 'GEL'),
                description: 'Order '.$i,
                creditAccount: new AccountIdentification(self::SANDBOX_CREDIT, 'GEL'),
                position: $i,
                transferExternalId: 'EXT-'.$i,
            );
        }

        $result = Tbc::transfers()->single()->import($orders);

        $this->assertCount(10, json_decode($this->apiRequests()[0]->body(), true)['singleTransferOrders']);
        $this->assertSame(1010, $result->transferIdFor(10));
    }

    public function test_duplicate_is_reported_as_its_own_exception(): void
    {
        $this->fakeApi([self::URL => Http::response($this->fixture('errors/duplicated_transfer'), 400)]);

        $this->expectException(TbcDuplicatedTransferException::class);

        Tbc::transfers()->single()->import(self::sandboxScenarios()['scenario 1, own account'][1]());
    }

    public function test_timeout_is_not_resent_and_the_order_can_be_found_by_external_id(): void
    {
        config(['tbc-sdk.http.retry_times' => 3]);
        $posts = 0;
        $this->fakeApi([
            self::URL => function () use (&$posts) {
                $posts++;
                throw new ConnectionException('timed out');
            },
            self::URL.'/12345' => Http::response($this->fixture('transfers/single_id')),
        ]);

        try {
            Tbc::transfers()->single()->import(self::sandboxScenarios()['scenario 1, own account'][1]());
            $this->fail('expected an outcome unknown exception');
        } catch (TbcTransferOutcomeUnknownException $e) {
            $this->assertSame(['12345'], $e->externalIds);
            $this->assertInstanceOf(TbcConnectionException::class, $e->getPrevious());
            $this->assertSame('POST', $e->getPrevious()->method);
        }

        $this->assertSame(1, $posts);
        $this->assertSame(502341, Tbc::transfers()->single()->findId('12345'));
    }

    public function test_status_of_the_guide_example(): void
    {
        $this->fakeApi([self::URL.'/502341/status' => Http::response($this->fixture('transfers/status_guide'))]);

        $status = Tbc::transfers()->single()->status(502341);

        $this->assertSame(self::URL.'/502341/status', $this->apiRequests()[0]->url());
        $this->assertSame('Completed', $status->status);
        $this->assertNull($status->singleStatus());
        $this->assertNotNull($status->singleTransferData);
        $this->assertSame(1, $status->singleTransferData->position);
        $this->assertSame(502341, $status->singleTransferData->transferId);
        $this->assertSame('Completed', $status->singleTransferData->transferStatus);
        $this->assertFalse($status->singleTransferData->hasError());
        $this->assertCount(1, $status->batchTransferData);
    }

    public function test_status_of_the_reference_example_reads_transfer_data(): void
    {
        $this->fakeApi([self::URL.'/19806/status' => Http::response($this->fixture('transfers/single_status_reference'))]);

        $status = Tbc::transfers()->single()->status('19806');

        $this->assertNotNull($status->singleTransferData);
        $this->assertSame(502341, $status->singleTransferData->transferId);
        // Empty strings from TBC are kept as null.
        $this->assertNull($status->singleTransferData->errorDetailEn);
        $this->assertSame([], $status->batchTransferData);
    }

    public function test_documented_status_values_map_to_the_enum(): void
    {
        $this->fakeApi([self::URL.'/1/status' => Http::response([
            'status' => 'Waiting for certification',
            'singleTransferData' => ['position' => 1, 'transferId' => '1', 'transferStatus' => 'Failed', 'errorDetailEN' => 'Insufficient funds', 'errorDetailGE' => 'არასაკმარისი თანხა'],
        ])]);

        $status = Tbc::transfers()->single()->status(1);

        $this->assertSame(SingleTransferStatus::WaitingForCertification, $status->singleStatus());
        $this->assertNotNull($status->singleTransferData);
        $this->assertSame(SingleTransferStatus::Failed, $status->singleTransferData->status());
        $this->assertTrue($status->singleTransferData->hasError());
        $this->assertSame('Insufficient funds', $status->singleTransferData->errorDetailEn);
        $this->assertSame('არასაკმარისი თანხა', $status->singleTransferData->errorDetailGe);
    }

    public function test_unknown_transfer_status_is_not_found(): void
    {
        $this->fakeApi([self::URL.'/184729/status' => Http::response($this->fixture('errors/transfer_not_found'), 404)]);

        try {
            Tbc::transfers()->single()->status(184729);
            $this->fail('expected a not found exception');
        } catch (TbcNotFoundException $e) {
            $this->assertSame('Transfer', $e->problem->objectType);
        }
    }

    public function test_find_id_sandbox_scenario_11_and_encoding(): void
    {
        $this->fakeApi([self::URL.'/*' => Http::response($this->fixture('transfers/single_id'))]);

        $this->assertSame(502341, Tbc::transfers()->single()->findId(12345));
        $this->assertSame(502341, Tbc::transfers()->single()->findId(' INV-7.1_a '));

        $urls = array_map(static fn ($r): string => $r->url(), $this->apiRequests());
        $this->assertSame([self::URL.'/12345', self::URL.'/INV-7.1_a'], $urls);
    }

    public function test_find_id_without_transfer_id_in_the_answer(): void
    {
        $this->fakeApi([self::URL.'/*' => Http::response(['something' => 1])]);

        $this->expectException(TbcUnexpectedResponseException::class);

        Tbc::transfers()->single()->findId('12345');
    }

    /**
     * @return array<string, array{callable(): mixed}>
     */
    public static function badIds(): array
    {
        return [
            'zero transfer id' => [fn () => Tbc::transfers()->single()->status(0)],
            'text transfer id' => [fn () => Tbc::transfers()->single()->status('abc')],
            'path in transfer id' => [fn () => Tbc::transfers()->single()->status('1/../2')],
            'blank external id' => [fn () => Tbc::transfers()->single()->findId(' ')],
            'external id with a slash' => [fn () => Tbc::transfers()->single()->findId('INV 7/1')],
            'external id of dots' => [fn () => Tbc::transfers()->single()->findId('..')],
        ];
    }

    /**
     * @param  callable(): mixed  $call
     */
    #[DataProvider('badIds')]
    public function test_bad_ids_are_refused_before_sending(callable $call): void
    {
        Http::fake();

        try {
            $call();
            $this->fail('expected an invalid argument exception');
        } catch (TbcInvalidArgumentException) {
        }

        Http::assertNothingSent();
    }
}
