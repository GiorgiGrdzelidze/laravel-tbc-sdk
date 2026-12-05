<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Auth\Dto\AccessToken;
use GiorgiGrdzelidze\TbcSdk\Auth\TokenManager;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcAuthenticationException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConfigurationException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConnectionException;
use GiorgiGrdzelidze\TbcSdk\Support\ClientCredentials;
use GiorgiGrdzelidze\TbcSdk\Support\TbcConfig;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class TokenManagerTest extends TestCase
{
    private function manager(): TokenManager
    {
        return $this->make(TokenManager::class);
    }

    public function test_token_request_matches_the_documented_shape(): void
    {
        $this->fakeApi([]);

        $this->assertSame('token-1', $this->manager()->for('accounts'));

        $requests = $this->tokenRequests();
        $this->assertCount(1, $requests);
        $request = $requests[0];
        $this->assertSame('POST', $request->method());
        $this->assertSame(self::TOKEN_URL, $request->url());
        $this->assertSame('Basic '.base64_encode('test-client-id:test-client-secret'), $request->header('Authorization')[0]);
        $this->assertStringStartsWith('application/x-www-form-urlencoded', $request->header('Content-Type')[0]);
        $this->assertSame(['grant_type' => 'client_credentials', 'scope' => 'bab_accounts'], $request->data());
    }

    public function test_transfers_use_their_own_scope_and_token(): void
    {
        Http::fake([
            self::TOKEN_URL => function (Request $request) {
                return Http::response($this->tokenResponse([
                    'access_token' => 'token-for-'.$request->data()['scope'],
                    'scope' => $request->data()['scope'],
                ]));
            },
        ]);

        $this->assertSame('token-for-bab_accounts', $this->manager()->for('accounts'));
        $this->assertSame('token-for-bab_transfers', $this->manager()->for('transfers'));
        $this->assertSame('token-for-bab_accounts', $this->manager()->for('accounts'));
        Http::assertSentCount(2);
    }

    public function test_documented_token_example_maps_onto_the_dto(): void
    {
        $token = AccessToken::fromArray($this->fixture('auth/token'));

        $this->assertSame('eyJhbGciOiJSUzI1NiIsInR5cCI6IkpXVCJ9...', $token->token());
        $this->assertSame('Bearer', $token->tokenType);
        $this->assertSame(3600, $token->expiresIn);
        $this->assertSame(1718550000, $token->issuedAt);
        $this->assertSame(['bab_accounts'], $token->scopes());
        $this->assertSame(array_diff_key($this->fixture('auth/token'), ['access_token' => true]), $token->toArray());
    }

    public function test_space_separated_scopes_are_split(): void
    {
        $token = AccessToken::fromArray(['access_token' => 'x', 'expires_in' => 1, 'scope' => 'bab_accounts bab_transfers']);

        $this->assertSame(['bab_accounts', 'bab_transfers'], $token->scopes());
        $this->assertSame([], AccessToken::fromArray(['access_token' => 'x'])->scopes());
    }

    public function test_token_is_reused_from_memory_and_from_the_cache(): void
    {
        $this->fakeApi([]);

        $this->manager()->for('accounts');
        $this->manager()->for('accounts');
        Http::assertSentCount(1);

        // A fresh manager (another request or worker) finds it in the cache.
        $fresh = new TokenManager(Cache::store(), Http::getFacadeRoot(), $this->make(TbcConfig::class), $this->make(ClientCredentials::class));
        $this->assertTrue($fresh->has('accounts'));
        $this->assertSame('token-1', $fresh->for('accounts'));
        Http::assertSentCount(1);
    }

    public function test_token_is_refreshed_safety_ttl_before_it_expires(): void
    {
        Http::fake([self::TOKEN_URL => Http::sequence()
            ->push($this->tokenResponse(['access_token' => 'first']))
            ->push($this->tokenResponse(['access_token' => 'second']))]);

        $manager = $this->manager();
        $this->assertSame('first', $manager->for('accounts'));

        $this->travel(3600 - 60 - 1)->seconds();
        $this->assertSame('first', $manager->for('accounts'));

        $this->travel(2)->seconds();
        $this->assertFalse($manager->has('accounts'));
        $this->assertSame('second', $manager->for('accounts'));
        Http::assertSentCount(2);
    }

    public function test_safety_ttl_is_configurable(): void
    {
        config(['tbc-sdk.token_cache.safety_ttl' => 600]);
        Http::fake([self::TOKEN_URL => Http::sequence()
            ->push($this->tokenResponse(['access_token' => 'first']))
            ->push($this->tokenResponse(['access_token' => 'second']))]);

        $manager = $this->manager();
        $manager->for('accounts');
        $this->travel(3000)->seconds();

        $this->assertSame('second', $manager->for('accounts'));
    }

    public function test_token_shorter_than_the_safety_margin_is_not_cached(): void
    {
        Http::fake([self::TOKEN_URL => Http::sequence()
            ->push($this->tokenResponse(['access_token' => 'short', 'expires_in' => 30]))
            ->push($this->tokenResponse(['access_token' => 'next', 'expires_in' => 30]))]);

        $manager = $this->manager();
        $this->assertSame('short', $manager->for('accounts'));
        $this->assertFalse($manager->has('accounts'));
        $this->assertSame('next', $manager->for('accounts'));
    }

    public function test_forget_drops_memory_and_cache(): void
    {
        Http::fake([self::TOKEN_URL => Http::sequence()
            ->push($this->tokenResponse(['access_token' => 'first']))
            ->push($this->tokenResponse(['access_token' => 'second']))]);

        $manager = $this->manager();
        $manager->for('accounts');
        $manager->forget('accounts');

        $this->assertFalse($manager->has('accounts'));
        $this->assertSame('second', $manager->for('accounts'));
    }

    public function test_cache_key_separates_environments_and_clients(): void
    {
        $this->fakeApi([]);
        $this->manager()->for('accounts');

        $production = new TokenManager(Cache::store(), Http::getFacadeRoot(), TbcConfig::fromArray([
            'environment' => 'production', 'client_id' => 'test-client-id',
        ]), new ClientCredentials('test-client-id', 's'));
        $otherClient = new TokenManager(Cache::store(), Http::getFacadeRoot(), TbcConfig::fromArray([
            'environment' => 'test', 'client_id' => 'another',
        ]), new ClientCredentials('another', 's'));

        $this->assertFalse($production->has('accounts'));
        $this->assertFalse($otherClient->has('accounts'));
    }

    public function test_missing_credentials_are_a_configuration_error(): void
    {
        config(['tbc-sdk.client_secret' => null]);
        Http::fake();

        try {
            $this->manager()->for('accounts');
            $this->fail('expected a configuration exception');
        } catch (TbcConfigurationException $e) {
            $this->assertStringContainsString('TBC_CLIENT_ID and TBC_CLIENT_SECRET', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_invalid_client_error_is_mapped(): void
    {
        Http::fake([self::TOKEN_URL => Http::response($this->fixture('auth/error_invalid_client'), 401)]);

        try {
            $this->manager()->for('accounts');
            $this->fail('expected an authentication exception');
        } catch (TbcAuthenticationException $e) {
            $this->assertSame(401, $e->status);
            $this->assertSame('invalid_client', $e->error);
            $this->assertSame('Client authentication failed.', $e->errorDescription);
            $this->assertStringContainsString("scope 'bab_accounts' failed: HTTP 401 invalid_client (Client authentication failed.)", $e->getMessage());
            $this->assertStringNotContainsString('test-client-secret', $e->getMessage());
        }
    }

    public function test_unsupported_grant_error_is_mapped(): void
    {
        Http::fake([self::TOKEN_URL => Http::response($this->fixture('auth/error_unsupported_grant'), 400)]);

        try {
            $this->manager()->for('transfers');
            $this->fail('expected an authentication exception');
        } catch (TbcAuthenticationException $e) {
            $this->assertSame(400, $e->status);
            $this->assertSame('unsupported_grant_type', $e->error);
            $this->assertSame('grant_type must be client_credentials', $e->errorDescription);
        }
    }

    public function test_non_json_token_error_keeps_the_status(): void
    {
        Http::fake([self::TOKEN_URL => Http::response('<html>Bad gateway</html>', 502)]);

        try {
            $this->manager()->for('accounts');
            $this->fail('expected an authentication exception');
        } catch (TbcAuthenticationException $e) {
            $this->assertSame(502, $e->status);
            $this->assertNull($e->error);
        }
    }

    public function test_success_without_access_token_is_refused(): void
    {
        Http::fake([self::TOKEN_URL => Http::response(['token_type' => 'Bearer', 'expires_in' => 3600])]);

        $this->expectException(TbcAuthenticationException::class);
        $this->expectExceptionMessage('did not contain access_token');

        $this->manager()->for('accounts');
    }

    public function test_unreachable_token_endpoint_is_an_authentication_error(): void
    {
        Http::fake([self::TOKEN_URL => fn () => throw new ConnectionException('timed out')]);

        $this->expectException(TbcAuthenticationException::class);
        $this->expectExceptionMessage('Could not reach the TBC token endpoint');

        $this->manager()->for('accounts');
    }

    public function test_token_request_is_tried_once_more_after_a_connection_failure(): void
    {
        $attempts = 0;
        Http::fake([self::TOKEN_URL => function () use (&$attempts) {
            $attempts++;
            if ($attempts === 1) {
                throw new ConnectionException('reset');
            }

            return Http::response($this->tokenResponse());
        }]);

        $this->assertSame('token-1', $this->manager()->for('accounts'));
        $this->assertSame(2, $attempts);
    }

    public function test_token_request_gives_up_after_two_connection_failures_and_keeps_the_cause(): void
    {
        $attempts = 0;
        Http::fake([self::TOKEN_URL => function () use (&$attempts) {
            $attempts++;

            throw new ConnectionException('reset');
        }]);

        try {
            $this->manager()->for('accounts');
            $this->fail('expected an authentication exception');
        } catch (TbcAuthenticationException $e) {
            $cause = $e->getPrevious();
            $this->assertInstanceOf(TbcConnectionException::class, $cause);
            $this->assertSame(ConnectionException::class, $cause->causeClass);
            $this->assertStringContainsString('reset', $e->getMessage());
        }

        $this->assertSame(2, $attempts);
    }

    public function test_a_refused_token_request_is_not_repeated(): void
    {
        Http::fake([self::TOKEN_URL => Http::response($this->fixture('auth/error_invalid_client'), 401)]);

        try {
            $this->manager()->for('accounts');
        } catch (TbcAuthenticationException) {
        }

        Http::assertSentCount(1);
    }
}
