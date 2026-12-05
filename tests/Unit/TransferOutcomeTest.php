<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcApiException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcBusinessValidationException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConnectionException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcDuplicatedTransferException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcGeneralErrorException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcHttpException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcInvalidArgumentException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcNotAuthorizedException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcNotFoundException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcTooManyRequestsException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcTransferOutcomeUnknownException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransfer;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\Money;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\SingleTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * After a transfer POST the SDK either knows the outcome or says it does not,
 * and it never sends the same POST twice on its own.
 */
final class TransferOutcomeTest extends TestCase
{
    private const SINGLE = self::BASE.'/bab/v1/transfers/single';

    private const BATCH = self::BASE.'/bab/v1/transfers/batch';

    /**
     * @param  array<string, mixed>  $overrides
     */
    private static function order(array $overrides = []): SingleTransferOrder
    {
        return new SingleTransferOrder(...array_merge([
            'debitAccount' => new AccountIdentification('GE29TB7777777777777777', 'GEL'),
            'transferType' => TransferType::ToOwnAccount,
            'amount' => new Money('10.00', 'GEL'),
            'description' => 'Invoice',
            'creditAccount' => new AccountIdentification('GE29TB9999999999999999', 'GEL'),
            'position' => 1,
            'transferExternalId' => 'EXT-1',
        ], $overrides));
    }

    private static function batch(): BatchTransfer
    {
        return new BatchTransfer(
            debitAccount: new AccountIdentification('GE29TB7777777777777777', 'GEL'),
            transferOrders: [new BatchTransferOrder(
                transferType: TransferType::ToOwnAccount,
                amount: new Money('1', 'GEL'),
                description: 'Salary',
                creditAccount: new AccountIdentification('GE29TB9999999999999999', 'GEL'),
            )],
            batchTransferExternalId: 'BATCH-1',
        );
    }

    /**
     * @return array<string, array{\Closure(): mixed, class-string}>
     */
    public static function unknownOutcomes(): array
    {
        return [
            '500 problem' => [fn () => Http::response(['type' => '/error-codes#SystemError', 'title' => 'System error', 'code' => 'SystemError'], 500), TbcGeneralErrorException::class],
            '500 html' => [fn () => Http::response('<html>Internal error</html>', 500), TbcGeneralErrorException::class],
            '502 html' => [fn () => Http::response('<html>502 Bad Gateway</html>', 502), TbcGeneralErrorException::class],
            '503 empty' => [fn () => Http::response('', 503), TbcGeneralErrorException::class],
            '504 html' => [fn () => Http::response('<html>504 Gateway Timeout</html>', 504), TbcGeneralErrorException::class],
            'read timeout' => [fn () => throw new ConnectionException('cURL error 28: Operation timed out'), TbcConnectionException::class],
            'redirect' => [fn () => Http::response('', 302), TbcHttpException::class],
            '2xx html' => [fn () => Http::response('<html>ok</html>', 200), TbcUnexpectedResponseException::class],
            'GENERAL_ERROR answered 400' => [fn () => Http::response(['title' => 'GENERAL_ERROR', 'traceId' => 't'], 400), TbcGeneralErrorException::class],
            'SystemError answered 400' => [fn () => Http::response(['code' => 'SystemError', 'traceId' => 't'], 400), TbcGeneralErrorException::class],
            'ApplicationError answered 422' => [fn () => Http::response(['type' => '/error-codes#ApplicationError'], 422), TbcGeneralErrorException::class],
            '408 empty' => [fn () => Http::response('', 408), TbcHttpException::class],
            '409 html' => [fn () => Http::response('<html>Conflict</html>', 409), TbcHttpException::class],
            '409 problem' => [fn () => Http::response(['type' => '/error-codes#VALIDATION_ERROR', 'title' => 'x', 'code' => 'VALIDATION_ERROR'], 409), TbcBusinessValidationException::class],
            '425 empty' => [fn () => Http::response('', 425), TbcHttpException::class],
        ];
    }

    /**
     * @param  \Closure(): mixed  $answer
     * @param  class-string  $cause
     */
    #[DataProvider('unknownOutcomes')]
    public function test_single_import_with_an_unknown_outcome_is_sent_once_and_says_so(\Closure $answer, string $cause): void
    {
        config(['tbc-sdk.http.retry_times' => 5]);
        $posts = 0;
        $this->fakeApi([self::SINGLE => function () use (&$posts, $answer) {
            $posts++;

            return $answer();
        }]);

        try {
            Tbc::transfers()->single()->import([self::order(), self::order(['position' => 2, 'transferExternalId' => 'EXT-2'])]);
            $this->fail('expected an outcome unknown exception');
        } catch (TbcTransferOutcomeUnknownException $e) {
            $this->assertInstanceOf($cause, $e->getPrevious());
            $this->assertSame(['EXT-1', 'EXT-2'], $e->externalIds);
            $this->assertStringContainsString('may exist', $e->getMessage());
            $this->assertStringContainsString('findId() (EXT-1, EXT-2)', $e->getMessage());
        }

        $this->assertSame(1, $posts, 'a transfer POST must never be sent twice');
    }

    /**
     * @param  \Closure(): mixed  $answer
     * @param  class-string  $cause
     */
    #[DataProvider('unknownOutcomes')]
    public function test_batch_import_with_an_unknown_outcome_is_sent_once_and_says_so(\Closure $answer, string $cause): void
    {
        config(['tbc-sdk.http.retry_times' => 5]);
        $posts = 0;
        $this->fakeApi([self::BATCH => function () use (&$posts, $answer) {
            $posts++;

            return $answer();
        }]);

        try {
            Tbc::transfers()->batch()->import(self::batch());
            $this->fail('expected an outcome unknown exception');
        } catch (TbcTransferOutcomeUnknownException $e) {
            $this->assertInstanceOf($cause, $e->getPrevious());
            $this->assertSame(['BATCH-1'], $e->externalIds);
        }

        $this->assertSame(1, $posts, 'a batch POST must never be sent twice');
    }

    /**
     * @return array<string, array{\Closure(): mixed, class-string}>
     */
    public static function knownRefusals(): array
    {
        return [
            'business validation' => [fn () => Http::response(['type' => '/error-codes#VALIDATION_ERROR', 'title' => 'x', 'code' => 'VALIDATION_ERROR'], 400), TbcBusinessValidationException::class],
            'duplicate' => [fn () => Http::response(['code' => 'DUPLICATED_SINGLE_TRANSFER_REQUEST', 'title' => 'x'], 400), TbcDuplicatedTransferException::class],
            'forbidden' => [fn () => Http::response(['code' => 'ForbiddenError', 'title' => 'x'], 403), TbcNotAuthorizedException::class],
            'rate limited' => [fn () => Http::response('', 429, ['Retry-After' => '30']), TbcTooManyRequestsException::class],
            'duplicate answered 409' => [fn () => Http::response(['code' => 'DUPLICATED_SINGLE_TRANSFER_REQUEST', 'title' => 'x'], 409), TbcDuplicatedTransferException::class],
            '400 html' => [fn () => Http::response('<html>Bad Request</html>', 400), TbcHttpException::class],
            '404 html' => [fn () => Http::response('<html>no route</html>', 404), TbcNotFoundException::class],
            '422 problem' => [fn () => Http::response(['type' => '/error-codes#Other', 'title' => 'x', 'code' => 'Other'], 422), TbcApiException::class],
        ];
    }

    /**
     * @param  \Closure(): mixed  $answer
     * @param  class-string  $class
     */
    #[DataProvider('knownRefusals')]
    public function test_a_refusal_is_thrown_as_it_is_because_nothing_was_processed(\Closure $answer, string $class): void
    {
        $this->fakeApi([self::SINGLE => $answer]);

        try {
            Tbc::transfers()->single()->import(self::order());
            $this->fail('expected '.$class);
        } catch (TbcTransferOutcomeUnknownException $e) {
            $this->fail('a refusal is a known outcome, got: '.$e->getMessage());
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e);
        }

        $this->assertCount(1, $this->apiRequests());
    }

    public function test_a_429_carries_retry_after(): void
    {
        $this->fakeApi([self::SINGLE => Http::response('', 429, ['Retry-After' => '30'])]);

        try {
            Tbc::transfers()->single()->import(self::order());
            $this->fail('expected a too many requests exception');
        } catch (TbcTooManyRequestsException $e) {
            $this->assertSame(30, $e->retryAfter);
        }
    }

    public function test_a_401_resends_the_post_once_with_a_new_token_because_the_token_is_refused_before_processing(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::sequence()->push($this->tokenResponse(['access_token' => 'old']))->push($this->tokenResponse(['access_token' => 'new'])),
            self::SINGLE => Http::sequence()
                ->push(['type' => '/error-codes#Unauthorized', 'title' => 'Unauthorized', 'code' => 'Unauthorized'], 401)
                ->push(['succeeded' => [['position' => 1, 'transferId' => 7]], 'failed' => []], 207),
        ]);

        $result = Tbc::transfers()->single()->import(self::order());

        $this->assertSame(7, $result->transferIdFor(1));
        $requests = $this->apiRequests();
        $this->assertCount(2, $requests);
        $this->assertSame('Bearer old', $requests[0]->header('Authorization')[0]);
        $this->assertSame('Bearer new', $requests[1]->header('Authorization')[0]);
        $this->assertSame($requests[0]->body(), $requests[1]->body());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function incompleteAnswers(): array
    {
        return [
            'empty object' => [[], 'answered for 0 of 2 orders'],
            'one answer for two orders' => [['succeeded' => [['position' => 1, 'transferId' => 7]], 'failed' => []], 'answered for 1 of 2 orders'],
            'wrong positions' => [['succeeded' => [['position' => 1, 'transferId' => 7]], 'failed' => [['position' => 3, 'errors' => ['x']]]], 'no answer for position 2'],
            'succeeded without an id' => [['succeeded' => [['position' => 1], ['position' => 2, 'transferId' => 8]], 'failed' => []], 'without a valid transferId'],
            'succeeded entry that is not an object' => [['succeeded' => [7, 8], 'failed' => []], 'succeeded entry'],
            'accepted and rejected at once' => [['succeeded' => [['position' => 1, 'transferId' => 7], ['position' => 2, 'transferId' => 8]], 'failed' => [['position' => 1, 'errors' => ['x']]]], 'position 1 is answered more than once'],
            'accepted under two ids' => [['succeeded' => [['position' => 1, 'transferId' => 7], ['position' => 1, 'transferId' => 9], ['position' => 2, 'transferId' => 8]], 'failed' => []], 'position 1 is answered more than once'],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('incompleteAnswers')]
    public function test_an_answer_that_does_not_cover_every_order_leaves_the_outcome_unknown(array $body, string $reason): void
    {
        $this->fakeApi([self::SINGLE => Http::response($body === [] ? '{}' : $body, 207)]);

        try {
            Tbc::transfers()->single()->import([self::order(), self::order(['position' => 2, 'transferExternalId' => 'EXT-2'])]);
            $this->fail('expected an outcome unknown exception');
        } catch (TbcTransferOutcomeUnknownException $e) {
            $this->assertInstanceOf(TbcUnexpectedResponseException::class, $e->getPrevious());
            $this->assertStringContainsString($reason, $e->getMessage());
            $this->assertSame(['EXT-1', 'EXT-2'], $e->externalIds);
        }
    }

    public function test_extra_and_repeated_entries_that_do_not_contradict_are_kept(): void
    {
        $this->fakeApi([self::SINGLE => Http::response([
            'succeeded' => [['position' => 1, 'transferId' => 7], ['position' => 1, 'transferId' => 7], ['position' => 3, 'transferId' => 9]],
            'failed' => [['position' => 2, 'errors' => ['x']], ['position' => 4, 'errors' => ['y']]],
        ], 207)]);

        $result = Tbc::transfers()->single()->import([self::order(), self::order(['position' => 2, 'transferExternalId' => 'EXT-2'])]);

        $this->assertSame(7, $result->transferIdFor(1));
        $this->assertSame(['x'], $result->errorsFor(2));
        $this->assertCount(3, $result->succeeded);
        $this->assertCount(2, $result->failed);
    }

    public function test_orders_without_positions_are_checked_by_count(): void
    {
        $this->fakeApi([self::SINGLE => Http::sequence()
            ->push(['succeeded' => [['transferId' => 7]], 'failed' => [['errors' => ['x']]]], 207)
            ->push(['succeeded' => [['transferId' => 7]], 'failed' => []], 207)]);
        $orders = [self::order(['position' => null]), self::order(['position' => null, 'transferExternalId' => 'EXT-2'])];

        $result = Tbc::transfers()->single()->import($orders);
        $this->assertCount(1, $result->succeeded);
        $this->assertCount(1, $result->failed);
        $this->assertFalse($result->allSucceeded());

        $this->expectException(TbcTransferOutcomeUnknownException::class);
        Tbc::transfers()->single()->import($orders);
    }

    public function test_an_import_without_external_ids_says_the_orders_can_only_be_found_in_internet_banking(): void
    {
        $this->fakeApi([self::SINGLE => fn () => throw new ConnectionException('reset')]);

        try {
            Tbc::transfers()->single()->import(self::order(['transferExternalId' => null]));
            $this->fail('expected an outcome unknown exception');
        } catch (TbcTransferOutcomeUnknownException $e) {
            $this->assertSame([], $e->externalIds);
            $this->assertStringContainsString('Business Internet Banking', $e->getMessage());
        }
    }

    public function test_order_lists_with_gaps_are_sent_as_json_arrays(): void
    {
        $this->fakeApi([
            self::SINGLE => Http::response(['succeeded' => [['position' => 2, 'transferId' => 1], ['position' => 3, 'transferId' => 2]], 'failed' => []], 207),
            self::BATCH => Http::response(['batchTransferId' => 1], 201),
        ]);
        $orders = array_filter(
            [self::order(['transferExternalId' => 'L0']), self::order(['position' => 2, 'transferExternalId' => 'L1']), self::order(['position' => 3, 'transferExternalId' => 'L2'])],
            static fn (SingleTransferOrder $o): bool => $o->transferExternalId !== 'L0',
        );
        $batchOrder = self::batch()->transferOrders[0];

        Tbc::transfers()->single()->import($orders);
        Tbc::transfers()->batch()->import(new BatchTransfer(self::batch()->debitAccount, [1 => $batchOrder, 5 => $batchOrder]));

        [$single, $batch] = $this->apiRequests();
        $this->assertStringContainsString('"singleTransferOrders":[{', $single->body());
        $this->assertStringContainsString('"transferOrders":[{', $batch->body());
    }

    public function test_external_ids_are_trimmed_once_and_the_lookup_uses_the_id_that_was_sent(): void
    {
        $sent = null;
        $this->fakeApi([
            self::SINGLE => function ($request) use (&$sent) {
                $sent = json_decode($request->body(), true)['singleTransferOrders'][0]['transferExternalId'];

                throw new ConnectionException('reset');
            },
            self::SINGLE.'/*' => Http::response(['transferId' => 7]),
        ]);
        $order = self::order(['transferExternalId' => ' INV-42 ']);

        try {
            Tbc::transfers()->single()->import($order);
        } catch (TbcTransferOutcomeUnknownException $e) {
            $this->assertSame(['INV-42'], $e->externalIds);
        }

        $this->assertSame('INV-42', $order->transferExternalId);
        $this->assertSame('INV-42', $sent);
        $this->assertSame(7, Tbc::transfers()->single()->findId($order->transferExternalId));
        $requests = $this->apiRequests();
        $this->assertSame(self::SINGLE.'/INV-42', $requests[count($requests) - 1]->url());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badExternalIds(): array
    {
        return [
            'slash' => ['INV/42'],
            'space inside' => ['INV 42'],
            'dot dot' => ['..'],
            'leading dot' => ['.hidden'],
            'question mark' => ['A?B'],
            'percent' => ['A%2F'],
            'non-ASCII' => ['ინვ-42'],
            '65 characters' => [str_repeat('a', 65)],
            'blank' => ['  '],
        ];
    }

    #[DataProvider('badExternalIds')]
    public function test_external_ids_outside_the_url_safe_rule_are_refused_everywhere(string $id): void
    {
        Http::fake();

        foreach ([
            'single order' => fn () => self::order(['transferExternalId' => $id]),
            'batch' => fn () => new BatchTransfer(self::batch()->debitAccount, self::batch()->transferOrders, $id),
            'single lookup' => fn () => Tbc::transfers()->single()->findId($id),
            'batch lookup' => fn () => Tbc::transfers()->batch()->findId($id),
        ] as $case => $call) {
            try {
                $call();
                $this->fail("expected {$case} to refuse '{$id}'");
            } catch (TbcInvalidArgumentException $e) {
                $this->assertStringContainsString('1 to 64 letters, digits', $e->getMessage(), $case);
            }
        }

        Http::assertNothingSent();
    }

    public function test_external_ids_at_the_limits_are_accepted(): void
    {
        $order = self::order(['transferExternalId' => str_repeat('a', 64)]);
        $numeric = self::order(['transferExternalId' => 269011]);

        $this->assertSame(64, strlen((string) $order->transferExternalId));
        $this->assertSame('269011', $numeric->transferExternalId);
        $this->assertSame('A.b_c-1', self::order(['transferExternalId' => 'A.b_c-1'])->transferExternalId);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidUtf8(): array
    {
        return [
            'description' => [['description' => "Caf\xE9 invoice"], 'order.description is not valid UTF-8'],
            'additional description' => [['additionalDescription' => "\xFF"], 'order.additionalDescription is not valid UTF-8'],
            'beneficiary name' => [['beneficiaryName' => "\xC3\x28"], 'order.beneficiaryName is not valid UTF-8'],
            'intermediary bank' => [['intermediaryBankName' => "\xE2\x82"], 'order.intermediaryBankName is not valid UTF-8'],
            'credit account' => [['creditAccount' => 'account'], 'account.accountNumber is not valid UTF-8'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidUtf8')]
    public function test_invalid_utf8_is_refused_before_sending(array $overrides, string $message): void
    {
        Http::fake();

        try {
            if (($overrides['creditAccount'] ?? null) === 'account') {
                $overrides['creditAccount'] = new AccountIdentification("GE29TB\xE9", 'GEL');
            }
            Tbc::transfers()->single()->import(self::order($overrides));
            $this->fail('expected an invalid argument exception');
        } catch (TbcInvalidArgumentException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_invalid_utf8_in_a_batch_name_is_refused(): void
    {
        $this->expectException(TbcInvalidArgumentException::class);
        $this->expectExceptionMessage('batch.batchName is not valid UTF-8');

        new BatchTransfer(self::batch()->debitAccount, self::batch()->transferOrders, 'B-1', "Salar\xEDes");
    }
}
