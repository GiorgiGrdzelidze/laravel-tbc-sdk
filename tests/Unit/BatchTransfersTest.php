<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcBusinessValidationException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConnectionException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcTransferOutcomeUnknownException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransfer;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\Money;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\BatchTransferStatus;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\SingleTransferStatus;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class BatchTransfersTest extends TestCase
{
    private const URL = self::BASE.'/bab/v1/transfers/batch';

    /**
     * The batch of sandbox scenario 8, built with the SDK.
     */
    private function scenario8(): BatchTransfer
    {
        return new BatchTransfer(
            debitAccount: new AccountIdentification('GE29TB7777777777777777', 'GEL'),
            batchTransferExternalId: '12345',
            batchName: 'Name',
            transferOrders: [
                new BatchTransferOrder(
                    transferType: TransferType::WithinBank,
                    amount: new Money(1, 'GEL'),
                    description: 'transfer within bank',
                    creditAccount: new AccountIdentification('GE44TB0600051509630891', 'GEL'),
                    position: 1,
                    documentNumber: 1,
                    additionalDescription: 'string',
                    beneficiaryName: 'Name',
                ),
                new BatchTransferOrder(
                    transferType: TransferType::ToOwnAccount,
                    amount: new Money(2, 'GEL'),
                    description: 'transfer to own account',
                    creditAccount: new AccountIdentification('GE41TB7849963286076183', 'GEL'),
                    position: 2,
                    documentNumber: 2,
                    additionalDescription: 'string',
                ),
                new BatchTransferOrder(
                    transferType: TransferType::ToOtherBankNationalCurrency,
                    amount: new Money(30, 'GEL'),
                    description: 'transfer to other bank',
                    creditAccount: new AccountIdentification('GE90BG0000000589021505', 'GEL'),
                    position: 3,
                    documentNumber: 3,
                    additionalDescription: 'string',
                    beneficiaryName: 'Other Bank Beneficiary',
                    beneficiaryTaxCode: '123456789',
                    beneficiaryBankCode: 'TB',
                    beneficiaryBankName: 'TBC Bank',
                ),
            ],
        );
    }

    public function test_sandbox_scenario_8_request_and_201_response(): void
    {
        $this->fakeApi([self::URL => Http::response($this->fixture('transfers/scenario8_batch_response'), 201)]);

        $result = Tbc::transfers()->batch()->import($this->scenario8());

        $this->assertSame(3364, $result->batchTransferId);
        $this->assertSame('12345', $result->batchTransferExternalId);
        $this->assertSame(['batchTransferId' => 3364, 'batchTransferExternalId' => '12345'], $result->toArray());
        $request = $this->apiRequests()[0];
        $this->assertSame('POST', $request->method());
        $this->assertSame(self::URL, $request->url());
        $this->assertEquals($this->fixture('transfers/scenario8_batch_request'), json_decode($request->body(), true));
        $this->assertSame('bab_transfers', $this->tokenRequests()[0]->data()['scope']);
    }

    public function test_reference_200_response(): void
    {
        $this->fakeApi([self::URL => Http::response(['batchTransferId' => 184729])]);

        $this->assertSame(184729, Tbc::transfers()->batch()->import($this->scenario8())->batchTransferId);
    }

    public function test_validate_receiver_identifier_is_sent_as_given(): void
    {
        $this->fakeApi([self::URL => Http::response(['batchTransferId' => 1])]);
        $batch = $this->scenario8();

        Tbc::transfers()->batch()->import(new BatchTransfer($batch->debitAccount, $batch->transferOrders, validateReceiverIdentifier: 'true'));

        $body = json_decode($this->apiRequests()[0]->body(), true);
        $this->assertSame('true', $body['validateReceiverIdentifier']);
        $this->assertArrayNotHasKey('batchTransferExternalId', $body);
        $this->assertArrayNotHasKey('batchName', $body);
    }

    public function test_import_without_batch_id_in_the_answer(): void
    {
        $this->fakeApi([self::URL => Http::sequence()->push([], 201)->push(['batchId' => 1], 201)]);

        foreach (['an empty list' => 2, 'an object without batchTransferId' => 2] as $case => $_) {
            try {
                Tbc::transfers()->batch()->import($this->scenario8());
                $this->fail('expected an outcome unknown exception for '.$case);
            } catch (TbcTransferOutcomeUnknownException $e) {
                $this->assertInstanceOf(TbcUnexpectedResponseException::class, $e->getPrevious(), $case);
                $this->assertSame(['12345'], $e->externalIds);
            }
        }
    }

    public function test_business_validation_error(): void
    {
        $this->fakeApi([self::URL => Http::response($this->fixture('errors/debit_account_not_assigned'), 400)]);

        try {
            Tbc::transfers()->batch()->import($this->scenario8());
            $this->fail('expected a business validation exception');
        } catch (TbcBusinessValidationException $e) {
            $this->assertStringContainsString('is not assigned to you', $e->getMessage());
        }
    }

    public function test_timeout_is_not_resent_and_the_batch_can_be_found(): void
    {
        config(['tbc-sdk.http.retry_times' => 3]);
        $posts = 0;
        $this->fakeApi([
            self::URL => function () use (&$posts) {
                $posts++;
                throw new ConnectionException('timed out');
            },
            self::URL.'/12345' => Http::response(['batchId' => 3364]),
        ]);

        try {
            Tbc::transfers()->batch()->import($this->scenario8());
            $this->fail('expected an outcome unknown exception');
        } catch (TbcTransferOutcomeUnknownException $e) {
            $this->assertInstanceOf(TbcConnectionException::class, $e->getPrevious());
        }

        $this->assertSame(1, $posts);
        $this->assertSame(3364, Tbc::transfers()->batch()->findId('12345'));
    }

    public function test_find_id_of_the_guide_example(): void
    {
        $this->fakeApi([self::URL.'/*' => Http::response($this->fixture('transfers/batch_id'))]);

        $this->assertSame(184729, Tbc::transfers()->batch()->findId('BATCH-2026-0001'));
        $this->assertSame(self::URL.'/BATCH-2026-0001', $this->apiRequests()[0]->url());
    }

    public function test_find_id_accepts_batch_transfer_id_key_and_refuses_neither(): void
    {
        $this->fakeApi([self::URL.'/*' => Http::sequence()->push(['batchTransferId' => 7])->push(['x' => 1])]);

        $this->assertSame(7, Tbc::transfers()->batch()->findId(1));

        $this->expectException(TbcUnexpectedResponseException::class);
        Tbc::transfers()->batch()->findId(1);
    }

    public function test_status_of_the_reference_example(): void
    {
        $this->fakeApi([self::URL.'/184729/status' => Http::response($this->fixture('transfers/batch_status_reference'))]);

        $status = Tbc::transfers()->batch()->status(184729);

        $this->assertSame(self::URL.'/184729/status', $this->apiRequests()[0]->url());
        $this->assertSame(BatchTransferStatus::FinishedWithErrors, $status->batchStatus());
        $this->assertNull($status->singleTransferData);
        $this->assertCount(2, $status->batchTransferData);

        [$first, $second] = $status->batchTransferData;
        $this->assertSame('Completed', $first->transferStatus);
        $this->assertFalse($first->hasError());
        $this->assertSame(SingleTransferStatus::Failed, $second->status());
        $this->assertSame('Insufficient funds', $second->errorDetailEn);
        $this->assertSame('არასაკმარისი თანხა', $second->errorDetailGe);
        $this->assertNull($second->failureReasonEn);
        $this->assertSame([
            'position' => 2,
            'transferId' => 502342,
            'transferStatus' => 'Failed',
            'errorDetailEN' => 'Insufficient funds',
            'errorDetailGE' => 'არასაკმარისი თანხა',
            'failureReasonEn' => null,
            'failureReasonGe' => null,
        ], $second->toArray());
        $this->assertSame('Finished with errors', $status->toArray()['status']);
    }

    public function test_bad_batch_id_is_refused_before_sending(): void
    {
        Http::fake();

        try {
            Tbc::transfers()->batch()->status('-3');
            $this->fail('expected an invalid argument exception');
        } catch (TbcInvalidArgumentException) {
        }

        try {
            Tbc::transfers()->batch()->findId('');
            $this->fail('expected an invalid argument exception');
        } catch (TbcInvalidArgumentException) {
        }

        Http::assertNothingSent();
    }

    public function test_batch_status_enum_values(): void
    {
        $this->assertSame(
            ['Uploading', 'Registered', 'Waiting for certification', 'In progress', 'Finished', 'Finished with errors', 'Failed', 'Cancelled', 'Error'],
            array_map(static fn (BatchTransferStatus $s): string => $s->value, BatchTransferStatus::cases()),
        );
        $this->assertSame(
            ['Initial state', 'Draft', 'Registered', 'Deleted', 'Waiting for certification', 'In progress', 'Error', 'Finished', 'Failed', 'Cancelled'],
            array_map(static fn (SingleTransferStatus $s): string => $s->value, SingleTransferStatus::cases()),
        );
    }
}
