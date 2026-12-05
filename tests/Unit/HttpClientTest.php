<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConnectionException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcGeneralErrorException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcHttpException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcNotAuthorizedException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnauthorizedException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcUnexpectedResponseException;
use GiorgiGrdzelidze\TbcSdk\Http\HttpClient;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

final class HttpClientTest extends TestCase
{
    private const URL = self::BASE.'/bab/v1/accounts/movements';

    private function client(): HttpClientContract
    {
        return $this->make(HttpClientContract::class);
    }

    private function tokenSequence(): void
    {
        Http::fake([self::TOKEN_URL => Http::sequence()
            ->push($this->tokenResponse(['access_token' => 'first']))
            ->push($this->tokenResponse(['access_token' => 'second']))
            ->push($this->tokenResponse(['access_token' => 'third']))]);
    }

    public function test_get_sends_bearer_token_and_query(): void
    {
        $this->fakeApi([self::URL.'*' => Http::response(['ok' => true])]);

        $result = $this->client()->get('accounts', self::URL, ['PageIndex' => 0]);

        $this->assertSame(['ok' => true], $result);
        $request = $this->apiRequests()[0];
        $this->assertSame('GET', $request->method());
        $this->assertSame('Bearer token-1', $request->header('Authorization')[0]);
        $this->assertSame('application/json', $request->header('Accept')[0]);
        $this->assertSame(['PageIndex' => '0'], $this->queryOf($request));
    }

    public function test_post_sends_json_body(): void
    {
        $this->fakeApi([self::BASE.'/bab/v1/transfers/single' => Http::response(['succeeded' => []], 207)]);

        $result = $this->client()->post('transfers', self::BASE.'/bab/v1/transfers/single', ['a' => 1]);

        $this->assertSame(['succeeded' => []], $result);
        $request = $this->apiRequests()[0];
        $this->assertSame('POST', $request->method());
        $this->assertSame('{"a":1}', $request->body());
        $this->assertStringStartsWith('application/json', $request->header('Content-Type')[0]);
    }

    public function test_401_gets_one_retry_with_a_new_token(): void
    {
        $this->tokenSequence();
        Http::fake([self::URL => Http::sequence()->push(null, 401)->push(['ok' => true])]);

        $this->assertSame(['ok' => true], $this->client()->get('accounts', self::URL));

        $api = $this->apiRequests();
        $this->assertCount(2, $api);
        $this->assertSame('Bearer first', $api[0]->header('Authorization')[0]);
        $this->assertSame('Bearer second', $api[1]->header('Authorization')[0]);
    }

    public function test_second_401_is_thrown_without_a_third_attempt(): void
    {
        $this->tokenSequence();
        Http::fake([self::URL => Http::response($this->fixture('errors/unauthorized'), 401)]);

        try {
            $this->client()->get('accounts', self::URL);
            $this->fail('expected an unauthorized exception');
        } catch (TbcUnauthorizedException $e) {
            $this->assertSame(401, $e->status);
        }

        $this->assertCount(2, $this->apiRequests());
        $this->assertCount(2, $this->tokenRequests());
    }

    public function test_post_with_401_is_resent_once_because_it_was_never_processed(): void
    {
        $this->tokenSequence();
        Http::fake([self::BASE.'/bab/v1/transfers/batch' => Http::sequence()->push(null, 401)->push(['batchTransferId' => 1])]);

        $this->assertSame(['batchTransferId' => 1], $this->client()->post('transfers', self::BASE.'/bab/v1/transfers/batch'));
        $this->assertCount(2, $this->apiRequests());
    }

    public function test_403_with_a_cached_token_gets_one_retry(): void
    {
        $this->tokenSequence();
        Http::fake([self::URL => Http::sequence()
            ->push(['ok' => 1])
            ->push($this->fixture('errors/not_authorized'), 403)
            ->push(['ok' => 2])]);

        $this->client()->get('accounts', self::URL);
        $this->assertSame(['ok' => 2], $this->client()->get('accounts', self::URL));

        $api = $this->apiRequests();
        $this->assertCount(3, $api);
        $this->assertSame('Bearer first', $api[1]->header('Authorization')[0]);
        $this->assertSame('Bearer second', $api[2]->header('Authorization')[0]);
    }

    public function test_403_with_a_fresh_token_is_thrown_at_once(): void
    {
        $this->tokenSequence();
        Http::fake([self::URL => Http::response($this->fixture('errors/not_authorized'), 403)]);

        try {
            $this->client()->get('accounts', self::URL);
            $this->fail('expected a not authorized exception');
        } catch (TbcNotAuthorizedException) {
        }

        $this->assertCount(1, $this->apiRequests());
        $this->assertCount(1, $this->tokenRequests());
    }

    public function test_403_on_a_post_is_never_resent(): void
    {
        $this->tokenSequence();
        Http::fake([self::BASE.'/bab/v1/transfers/single' => Http::sequence()
            ->push(['ok' => 1])
            ->push($this->fixture('errors/not_authorized'), 403)]);

        $this->client()->post('transfers', self::BASE.'/bab/v1/transfers/single');

        try {
            $this->client()->post('transfers', self::BASE.'/bab/v1/transfers/single');
            $this->fail('expected a not authorized exception');
        } catch (TbcNotAuthorizedException) {
        }

        $this->assertCount(2, $this->apiRequests());
    }

    public function test_get_is_retried_on_connection_failure(): void
    {
        config(['tbc-sdk.http.retry_times' => 3]);
        $attempts = 0;
        $this->fakeApi([self::URL => function () use (&$attempts) {
            $attempts++;
            if ($attempts < 3) {
                throw new ConnectionException('reset');
            }

            return Http::response(['ok' => true]);
        }]);

        $this->assertSame(['ok' => true], $this->client()->get('accounts', self::URL));
        $this->assertSame(3, $attempts);
    }

    public function test_get_gives_up_after_retry_times_attempts(): void
    {
        config(['tbc-sdk.http.retry_times' => 2]);
        $attempts = 0;
        $this->fakeApi([self::URL => function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('timed out');
        }]);

        try {
            $this->client()->get('accounts', self::URL);
            $this->fail('expected a connection exception');
        } catch (TbcConnectionException $e) {
            $this->assertSame('GET', $e->method);
            $this->assertSame(ConnectionException::class, $e->causeClass);
            $this->assertSame('timed out', $e->causeMessage);
            $this->assertNull($e->getPrevious());
        }

        $this->assertSame(2, $attempts);
    }

    public function test_post_is_never_retried_on_connection_failure(): void
    {
        config(['tbc-sdk.http.retry_times' => 5]);
        $attempts = 0;
        $this->fakeApi([self::BASE.'/bab/v1/transfers/single' => function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('timed out');
        }]);

        try {
            $this->client()->post('transfers', self::BASE.'/bab/v1/transfers/single', ['x' => 1]);
            $this->fail('expected a connection exception');
        } catch (TbcConnectionException $e) {
            $this->assertSame('POST', $e->method);
        }

        $this->assertSame(1, $attempts, 'a transfer must never be sent twice');
    }

    public function test_http_error_status_is_not_retried(): void
    {
        config(['tbc-sdk.http.retry_times' => 3]);
        $this->fakeApi([self::URL => Http::response($this->fixture('errors/general_error'), 500)]);

        try {
            $this->client()->get('accounts', self::URL);
        } catch (TbcHttpException) {
        }

        $this->assertCount(1, $this->apiRequests());
    }

    public function test_non_json_success_body_is_refused(): void
    {
        $this->fakeApi([self::URL => Http::response('OK')]);

        $this->expectException(TbcUnexpectedResponseException::class);

        $this->client()->get('accounts', self::URL);
    }

    public function test_tokens_accessor(): void
    {
        $client = $this->make(HttpClient::class);

        $this->assertFalse($client->tokens()->has('accounts'));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function gatewayStatuses(): array
    {
        return ['HTTP 502' => [502], 'HTTP 503' => [503], 'HTTP 504' => [504]];
    }

    #[DataProvider('gatewayStatuses')]
    public function test_get_is_retried_on_a_gateway_status(int $status): void
    {
        config(['tbc-sdk.http.retry_times' => 3]);
        $this->fakeApi([self::URL => Http::sequence()->push('<html>gateway</html>', $status)->push('', $status)->push(['ok' => true])]);

        $this->assertSame(['ok' => true], $this->client()->get('accounts', self::URL));
        $this->assertCount(3, $this->apiRequests());
    }

    #[DataProvider('gatewayStatuses')]
    public function test_get_gives_up_on_a_gateway_status_after_retry_times(int $status): void
    {
        config(['tbc-sdk.http.retry_times' => 2]);
        $this->fakeApi([self::URL => Http::response('<html>gateway</html>', $status)]);

        try {
            $this->client()->get('accounts', self::URL);
            $this->fail('expected a general error exception');
        } catch (TbcGeneralErrorException $e) {
            $this->assertSame($status, $e->status);
        }

        $this->assertCount(2, $this->apiRequests());
    }

    #[DataProvider('gatewayStatuses')]
    public function test_post_is_never_retried_on_a_gateway_status(int $status): void
    {
        config(['tbc-sdk.http.retry_times' => 5]);
        $this->fakeApi([self::BASE.'/bab/v1/transfers/single' => Http::response('', $status)]);

        try {
            $this->client()->post('transfers', self::BASE.'/bab/v1/transfers/single', ['x' => 1]);
        } catch (TbcGeneralErrorException) {
        }

        $this->assertCount(1, $this->apiRequests());
    }

    public function test_a_500_is_not_retried_even_for_a_get(): void
    {
        config(['tbc-sdk.http.retry_times' => 3]);
        $this->fakeApi([self::URL => Http::response('', 500)]);

        try {
            $this->client()->get('accounts', self::URL);
        } catch (TbcGeneralErrorException) {
        }

        $this->assertCount(1, $this->apiRequests());
    }

    public function test_requests_carry_both_timeouts_and_do_not_follow_redirects(): void
    {
        config(['tbc-sdk.http.timeout' => 12, 'tbc-sdk.http.connect_timeout' => 4]);
        $options = [];
        $this->fakeApi([self::URL => function ($request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response(['ok' => true]);
        }]);

        $this->client()->get('accounts', self::URL);

        $this->assertSame(12, $options['timeout']);
        $this->assertSame(4, $options['connect_timeout']);
        $this->assertFalse($options['allow_redirects']);
    }
}
