<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use Carbon\CarbonImmutable;
use GiorgiGrdzelidze\TbcSdk\Auth\TokenManager;
use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcAuthenticationException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConnectionException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcHttpException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcSdkException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcTransferOutcomeUnknownException;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;
use GiorgiGrdzelidze\TbcSdk\Http\Transport;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransfer;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\BatchTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\Money;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\SingleTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Endpoints\BatchTransfersEndpoint;
use GiorgiGrdzelidze\TbcSdk\Transfers\Endpoints\SingleTransfersEndpoint;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException as GuzzleRequestException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Response as PsrResponse;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Whatever the HTTP layer throws, every SDK call throws a TbcSdkException: a
 * GET is tried again and reports a connection failure, a transfer POST is sent
 * once and reports an unknown outcome.
 */
final class TransportFailureTest extends TestCase
{
    private const API = self::BASE.'/bab/v1/*';

    /** @var list<\Throwable> */
    private array $raised = [];

    /**
     * @return array<string, \Closure(Request): \Throwable>
     */
    private static function throwables(): array
    {
        return [
            'guzzle connect' => static fn (Request $r): \Throwable => new ConnectException('cURL error 7: Failed to connect', $r->toPsrRequest()),
            'guzzle request without response (cURL 56)' => static fn (Request $r): \Throwable => new GuzzleRequestException('cURL error 56: Recv failure: Connection reset by peer', $r->toPsrRequest()),
            'guzzle broken body after 2xx headers (cURL 18)' => static fn (Request $r): \Throwable => self::withResponse($r, new PsrResponse(207)),
            'guzzle broken body after 4xx headers (cURL 18)' => static fn (Request $r): \Throwable => self::withResponse($r, new PsrResponse(400, [], '{"title":"x"')),
            'guzzle broken body after 5xx headers (cURL 18)' => static fn (Request $r): \Throwable => self::withResponse($r, new PsrResponse(502, [], '<html>')),
            'guzzle transfer' => static fn (Request $r): \Throwable => self::transfer($r),
            'laravel connection' => static fn (): \Throwable => new ConnectionException('cURL error 28: Operation timed out'),
            'laravel request 4xx' => static fn (): \Throwable => new RequestException(new Response(new PsrResponse(400, [], '{"title":"x"'))),
            'laravel request 5xx' => static fn (): \Throwable => new RequestException(new Response(new PsrResponse(502, [], '<html>'))),
            'runtime' => static fn (): \Throwable => new \RuntimeException('middleware broke'),
            'json' => static fn (): \Throwable => new \JsonException('Syntax error'),
            'error' => static fn (): \Throwable => new \TypeError('wrong type'),
        ];
    }

    private static function withResponse(Request $request, PsrResponse $response): \Throwable
    {
        $message = 'cURL error 18: transfer closed with outstanding read data remaining';

        // Guzzle 8 has a class of its own for an answer cut short; Guzzle 7 throws its RequestException
        $cutShort = 'GuzzleHttp\\Exception\\ResponseTransferException';

        return self::raise(class_exists($cutShort) ? $cutShort : GuzzleRequestException::class, $message, $request->toPsrRequest(), $response);
    }

    /**
     * An exception whose constructor differs between the Guzzle versions the SDK runs on.
     */
    private static function raise(string $class, mixed ...$arguments): \Throwable
    {
        $exception = new $class(...$arguments);

        return $exception instanceof \Throwable ? $exception : throw new \LogicException($class.' cannot be thrown');
    }

    private static function transfer(Request $request): \Throwable
    {
        $class = new \ReflectionClass(TransferException::class);

        return ($class->getConstructor()?->getNumberOfRequiredParameters() ?? 0) > 1
            ? $class->newInstance('Too many redirects', $request->toPsrRequest())
            : $class->newInstance('Too many redirects');
    }

    /**
     * @return array<string, \Closure(): mixed>
     */
    private static function gets(): array
    {
        $from = CarbonImmutable::parse('2026-06-01');
        $to = CarbonImmutable::parse('2026-06-30');

        return [
            'movements page' => static fn (): mixed => Tbc::accounts()->movements()->page('GE48TB7873440574631292', 'GEL', $from, $to),
            'movements stream' => static fn (): mixed => iterator_to_array(Tbc::accounts()->movements()->stream(from: $from, to: $to)),
            'movement by id' => static fn (): mixed => Tbc::accounts()->movements()->find('018745219864.1'),
            'statement' => static fn (): mixed => Tbc::accounts()->statement()->get('GE48TB7873440574631292', 'GEL', $from, $to),
            'balance' => static fn (): mixed => Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL'),
            'single status' => static fn (): mixed => Tbc::transfers()->single()->status(7),
            'single id lookup' => static fn (): mixed => Tbc::transfers()->single()->findId('EXT-1'),
            'batch status' => static fn (): mixed => Tbc::transfers()->batch()->status(7),
            'batch id lookup' => static fn (): mixed => Tbc::transfers()->batch()->findId('BATCH-1'),
        ];
    }

    /**
     * @return array<string, array{\Closure(): mixed, list<string>}>
     */
    private static function posts(): array
    {
        $debit = new AccountIdentification('GE29TB7777777777777777', 'GEL');
        $credit = new AccountIdentification('GE29TB9999999999999999', 'GEL');

        return [
            'single import' => [static fn (): mixed => Tbc::transfers()->single()->import(new SingleTransferOrder(
                debitAccount: $debit,
                transferType: TransferType::ToOwnAccount,
                amount: new Money('10.00', 'GEL'),
                description: 'Invoice',
                creditAccount: $credit,
                position: 1,
                transferExternalId: 'EXT-1',
            )), ['EXT-1']],
            'batch import' => [static fn (): mixed => Tbc::transfers()->batch()->import(new BatchTransfer(
                debitAccount: $debit,
                transferOrders: [new BatchTransferOrder(TransferType::ToOwnAccount, new Money('1', 'GEL'), 'Salary', $credit)],
                batchTransferExternalId: 'BATCH-1',
            )), ['BATCH-1']],
        ];
    }

    /**
     * @return array<string, array{\Closure(): mixed, \Closure(Request): \Throwable}>
     */
    public static function getFailures(): array
    {
        $cases = [];
        foreach (self::gets() as $call => $run) {
            foreach (self::throwables() as $name => $throwable) {
                $cases["{$call}: {$name}"] = [$run, $throwable];
            }
        }

        return $cases;
    }

    /**
     * @return array<string, array{\Closure(): mixed, list<string>, \Closure(Request): \Throwable}>
     */
    public static function postFailures(): array
    {
        $cases = [];
        foreach (self::posts() as $call => [$run, $externalIds]) {
            foreach (self::throwables() as $name => $throwable) {
                $cases["{$call}: {$name}"] = [$run, $externalIds, $throwable];
            }
        }

        return $cases;
    }

    /**
     * @return array<string, array{\Closure(): mixed, \Closure(Request): \Throwable}>
     */
    public static function tokenFailures(): array
    {
        $cases = [];
        foreach ([...self::gets(), ...array_map(static fn (array $post): \Closure => $post[0], self::posts())] as $call => $run) {
            foreach (self::throwables() as $name => $throwable) {
                $cases["{$call}: {$name}"] = [$run, $throwable];
            }
        }

        return $cases;
    }

    /**
     * @param  \Closure(): mixed  $run
     * @param  \Closure(Request): \Throwable  $throwable
     */
    #[DataProvider('getFailures')]
    public function test_a_get_that_fails_in_transit_is_tried_again_and_throws_a_connection_exception(\Closure $run, \Closure $throwable): void
    {
        config(['tbc-sdk.http.retry_times' => 3]);
        $attempts = 0;
        $this->fakeApi([self::API => function (Request $request) use (&$attempts, $throwable): never {
            $attempts++;
            $failure = $throwable($request);
            $this->raised[] = $failure;

            throw $failure;
        }]);

        try {
            $run();
            $this->fail('expected a connection exception');
        } catch (TbcConnectionException $e) {
            $this->assertInstanceOf(TbcSdkException::class, $e);
            $this->assertSame('GET', $e->method);
            $this->assertCount(3, $this->raised);
            $thrown = $this->raised[2];
            $this->assertNotNull($e->causeClass);
            $this->assertNotSame('', (string) $e->causeMessage);
            // Laravel rewraps some Guzzle exceptions; an exception that arrives as thrown keeps its message.
            if ($e->causeClass === $thrown::class) {
                $this->assertSame($thrown->getMessage(), $e->causeMessage);
            }
            $this->assertStringContainsString((string) $e->causeMessage, $e->getMessage());
            $this->assertNull($e->getPrevious());
        }

        $this->assertSame(3, $attempts);
    }

    /**
     * @param  \Closure(): mixed  $run
     * @param  list<string>  $externalIds
     * @param  \Closure(Request): \Throwable  $throwable
     */
    #[DataProvider('postFailures')]
    public function test_a_transfer_post_that_fails_in_transit_is_sent_once_and_its_outcome_is_unknown(\Closure $run, array $externalIds, \Closure $throwable): void
    {
        config(['tbc-sdk.http.retry_times' => 3]);
        $attempts = 0;
        $this->fakeApi([self::API => function (Request $request) use (&$attempts, $throwable): never {
            $attempts++;

            throw $throwable($request);
        }]);

        try {
            $run();
            $this->fail('expected an outcome unknown exception');
        } catch (TbcTransferOutcomeUnknownException $e) {
            $cause = $e->getPrevious();
            $this->assertInstanceOf(TbcConnectionException::class, $cause);
            $this->assertSame('POST', $cause->method);
            $this->assertNull($cause->getPrevious());
            $this->assertSame($externalIds, $e->externalIds);
        }

        $this->assertSame(1, $attempts, 'a transfer POST must never be sent twice');
    }

    /**
     * @param  \Closure(): mixed  $run
     * @param  \Closure(Request): \Throwable  $throwable
     */
    #[DataProvider('tokenFailures')]
    public function test_a_token_request_that_fails_in_transit_is_tried_once_more_and_nothing_else_is_sent(\Closure $run, \Closure $throwable): void
    {
        $attempts = 0;
        Http::preventStrayRequests();
        Http::fake([self::TOKEN_URL => function (Request $request) use (&$attempts, $throwable): never {
            $attempts++;

            throw $throwable($request);
        }]);

        try {
            $run();
            $this->fail('expected an authentication exception');
        } catch (TbcAuthenticationException $e) {
            $this->assertInstanceOf(TbcSdkException::class, $e);
            $cause = $e->getPrevious();
            $this->assertInstanceOf(TbcConnectionException::class, $cause);
            $this->assertNull($cause->getPrevious());
            $this->assertStringContainsString('Could not reach the TBC token endpoint', $e->getMessage());
        }

        $this->assertSame(2, $attempts);
        $this->assertSame([], $this->apiRequests());
    }

    public function test_a_post_resent_after_a_401_that_then_fails_in_transit_has_an_unknown_outcome(): void
    {
        $posts = 0;
        $this->fakeApi([self::API => function () use (&$posts) {
            $posts++;

            return $posts === 1 ? Http::response('', 401) : throw new \RuntimeException('reset');
        }]);

        try {
            self::posts()['single import'][0]();
            $this->fail('expected an outcome unknown exception');
        } catch (TbcTransferOutcomeUnknownException $e) {
            $this->assertInstanceOf(TbcConnectionException::class, $e->getPrevious());
        }

        $this->assertSame(2, $posts);
    }

    public function test_a_get_recovers_when_a_later_attempt_goes_through(): void
    {
        config(['tbc-sdk.http.retry_times' => 3]);
        $attempts = 0;
        $this->fakeApi([self::API => function (Request $request) use (&$attempts) {
            $attempts++;

            return $attempts < 3
                ? throw new GuzzleRequestException('cURL error 56: Recv failure', $request->toPsrRequest())
                : Http::response(['transferId' => 9]);
        }]);

        $this->assertSame(9, Tbc::transfers()->single()->findId('EXT-1'));
        $this->assertSame(3, $attempts);
    }

    public function test_a_complete_4xx_answer_with_an_unreadable_body_is_a_refusal_not_an_unknown_outcome(): void
    {
        $this->fakeApi([self::API => Http::response('{"title":"x"', 400)]);

        try {
            self::posts()['single import'][0]();
            $this->fail('expected an HTTP exception');
        } catch (TbcHttpException $e) {
            $this->assertSame(400, $e->status);
            $this->assertSame('{"title":"x"', $e->body);
        }
    }

    public function test_a_stray_request_under_prevent_stray_requests_names_its_cause(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::TOKEN_URL => Http::response($this->tokenResponse())]);

        try {
            Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');
            $this->fail('expected a connection exception');
        } catch (TbcConnectionException $e) {
            $this->assertStringContainsString('without a matching fake', $e->getMessage());
        }
    }

    public function test_an_unfaked_import_and_an_unfaked_token_url_under_prevent_stray_requests(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::TOKEN_URL => Http::response($this->tokenResponse())]);

        try {
            self::posts()['single import'][0]();
            $this->fail('expected an unknown outcome');
        } catch (TbcTransferOutcomeUnknownException $e) {
            $this->assertInstanceOf(TbcConnectionException::class, $e->getPrevious());
            $this->assertStringContainsString('without a matching fake', $e->getPrevious()->getMessage());
        }
    }

    public function test_an_unfaked_token_url_under_prevent_stray_requests_is_an_authentication_failure(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::API => Http::response([])]);

        $this->expectException(TbcAuthenticationException::class);

        Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');
    }

    public function test_an_app_wide_http_errors_option_does_not_turn_an_answer_into_a_connection_failure(): void
    {
        Http::globalOptions(['http_errors' => true]);
        $this->fakeApi([self::API => Http::response(['title' => 'VALIDATION_ERROR', 'status' => 400, 'code' => 'VALIDATION_ERROR'], 400)]);

        try {
            self::posts()['single import'][0]();
            $this->fail('expected a refusal');
        } catch (TbcTransferOutcomeUnknownException $e) {
            $this->fail('a complete 400 was reported as an unknown outcome');
        } catch (TbcHttpException $e) {
            $this->assertSame(400, $e->status);
        }
    }

    public function test_a_401_still_refreshes_the_token_under_an_app_wide_http_errors_option(): void
    {
        Http::globalOptions(['http_errors' => true]);
        $answers = [Http::response([], 401), Http::response(['transferId' => 9])];
        $this->fakeApi([self::API => function () use (&$answers) {
            return array_shift($answers);
        }]);

        $this->assertSame(9, Tbc::transfers()->single()->findId('EXT-1'));
        $this->assertCount(2, $this->tokenRequests());
    }

    public function test_attempts_are_spaced_by_the_configured_pause(): void
    {
        config(['tbc-sdk.http.retry_times' => 3, 'tbc-sdk.http.retry_sleep_ms' => 250]);
        Sleep::fake();
        $this->fakeApi([self::API => Http::response('', 503)]);

        try {
            Tbc::transfers()->single()->findId('EXT-1');
            $this->fail('expected the last 503');
        } catch (TbcSdkException) {
            Sleep::assertSleptTimes(2);
            Sleep::assertSequence([Sleep::usleep(250000), Sleep::usleep(250000)]);
        }
    }

    public function test_an_answer_whose_body_breaks_while_it_is_read_is_a_connection_failure(): void
    {
        $this->fakeApi([self::API => fn () => Create::promiseFor(new PsrResponse(200, [], FnStream::decorate(
            Utils::streamFor(''),
            ['__toString' => static fn () => throw new \RuntimeException('cURL error 18: transfer closed with outstanding read data remaining')],
        )))]);

        try {
            Tbc::transfers()->single()->findId('EXT-1');
            $this->fail('expected a connection exception');
        } catch (TbcConnectionException $e) {
            $this->assertStringContainsString('cURL error 18', $e->getMessage());
        }
    }

    public function test_the_token_manager_and_the_transport_cannot_be_cloned(): void
    {
        foreach ([TokenManager::class, Transport::class] as $class) {
            $clone = new \ReflectionMethod($class, '__clone');
            $this->assertTrue($clone->isPrivate(), $class);
        }
    }

    public function test_an_import_through_another_http_client_that_throws_its_own_exception_has_an_unknown_outcome(): void
    {
        $client = new class implements HttpClientContract
        {
            public function get(string $domain, string $url, array $query = []): array
            {
                return [];
            }

            public function post(string $domain, string $url, array $body = []): array
            {
                throw new \RuntimeException('socket closed');
            }
        };
        $debit = new AccountIdentification('GE29TB7777777777777777', 'GEL');
        $credit = new AccountIdentification('GE29TB9999999999999999', 'GEL');

        $imports = [
            fn (): mixed => (new SingleTransfersEndpoint($client, self::BASE))->import(new SingleTransferOrder($debit, TransferType::ToOwnAccount, new Money('1', 'GEL'), 'Invoice', $credit)),
            fn (): mixed => (new BatchTransfersEndpoint($client, self::BASE))->import(new BatchTransfer($debit, [new BatchTransferOrder(TransferType::ToOwnAccount, new Money('1', 'GEL'), 'Salary', $credit)])),
        ];

        foreach ($imports as $import) {
            try {
                $import();
                $this->fail('expected an outcome unknown exception');
            } catch (TbcTransferOutcomeUnknownException $e) {
                $this->assertInstanceOf(TbcConnectionException::class, $e->getPrevious());
                $this->assertStringContainsString('socket closed', $e->getMessage());
            }
        }
    }
}
