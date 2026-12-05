<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Auth\Dto\AccessToken;
use GiorgiGrdzelidze\TbcSdk\Auth\TokenManager;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConfigurationException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConnectionException;
use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcSdkException;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;
use GiorgiGrdzelidze\TbcSdk\Http\HttpClient;
use GiorgiGrdzelidze\TbcSdk\Support\ClientCredentials;
use GiorgiGrdzelidze\TbcSdk\Support\TbcConfig;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\AccountIdentification;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\Money;
use GiorgiGrdzelidze\TbcSdk\Transfers\Dto\SingleTransferOrder;
use GiorgiGrdzelidze\TbcSdk\Transfers\Enums\TransferType;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException as GuzzleRequestException;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

/**
 * The client secret and the access tokens never show up in dumps or traces:
 * var_dump(), print_r(), var_export(), an array cast, json_encode(), Symfony's
 * dump()/dd(), and serialize() where it is not refused.
 */
final class SecretsTest extends TestCase
{
    private const SECRET = 'test-client-secret';

    private const TOKEN = 'token-1';

    private function dumps(mixed $value): string
    {
        ob_start();
        var_dump($value);
        $dump = (string) ob_get_clean();

        return $dump.print_r($value, true).var_export($value, true);
    }

    public function test_config_carries_no_secret(): void
    {
        $config = Tbc::config();

        $this->assertStringNotContainsString(self::SECRET, $this->dumps($config));
        $this->assertFalse(property_exists($config, 'clientSecret'));
        $this->assertFalse(method_exists($config, 'clientSecret'));
        $this->assertSame('test-client-id', $config->clientId);
    }

    public function test_credentials_hide_the_secret_from_every_dump(): void
    {
        $credentials = $this->make(ClientCredentials::class);

        $dump = $this->dumps($credentials);
        $this->assertStringNotContainsString(self::SECRET, $dump);
        $this->assertStringContainsString('[redacted]', $dump);
        $this->assertSame(self::SECRET, $credentials->secret());
    }

    public function test_credentials_refuse_to_be_serialized(): void
    {
        $this->expectException(TbcConfigurationException::class);

        serialize($this->make(ClientCredentials::class));
    }

    public function test_the_token_manager_dump_shows_no_token_or_secret(): void
    {
        $this->fakeApi([]);
        $manager = $this->make(TokenManager::class);
        $manager->for('accounts');

        ob_start();
        var_dump($manager);
        $dump = (string) ob_get_clean().print_r($manager, true);

        $this->assertStringNotContainsString(self::TOKEN, $dump);
        $this->assertStringNotContainsString(self::SECRET, $dump);
    }

    public function test_exception_traces_carry_neither_the_token_nor_the_secret(): void
    {
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');

        try {
            $this->fakeApi([self::BASE.'/bab/v1/accounts/*' => fn () => throw new ConnectionException('reset')]);

            try {
                Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');
                $this->fail('expected a connection exception');
            } catch (TbcConnectionException $e) {
                $this->assertTraceIsClean($e);
            }

            Http::fake([self::TOKEN_URL => fn () => throw new ConnectionException('reset')]);
            $this->make(TokenManager::class)->forget('accounts');

            try {
                Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');
                $this->fail('expected an authentication exception');
            } catch (TbcSdkException $e) {
                $this->assertTraceIsClean($e);
            }
        } finally {
            ini_set('zend.exception_ignore_args', (string) $previous);
        }
    }

    private function assertTraceIsClean(\Throwable $e): void
    {
        for ($x = $e; $x !== null; $x = $x->getPrevious()) {
            $this->assertStringNotContainsString(self::TOKEN, $x->getTraceAsString());
            $this->assertStringNotContainsString(self::SECRET, $x->getTraceAsString());
            foreach ($x->getTrace() as $frame) {
                foreach ($frame['args'] ?? [] as $arg) {
                    $this->assertNotSame(self::TOKEN, $arg, ($frame['class'] ?? '').'::'.$frame['function']);
                    $this->assertNotSame(self::SECRET, $arg, ($frame['class'] ?? '').'::'.$frame['function']);
                }
            }
            $this->assertStringNotContainsString(self::SECRET, $x->getMessage());
        }
    }

    /**
     * Everything a developer or a logger may print of a value.
     */
    private function everyDump(mixed $value): string
    {
        $dumper = new CliDumper;
        $dumper->setColors(false);
        $out = $this->dumps($value).$dumper->dump((new VarCloner)->cloneVar($value), true);
        $out .= print_r((array) $value, true).json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR);

        try {
            $out .= serialize($value);
        } catch (\Throwable) {
        }

        return $out;
    }

    private function assertNoSecret(string $dump, string $what): void
    {
        $this->assertNotSame('', $dump);
        foreach ([self::SECRET, self::TOKEN, base64_encode('test-client-id:'.self::SECRET)] as $secret) {
            $this->assertStringNotContainsString($secret, $dump, $what);
        }
    }

    public function test_no_dump_of_the_credentials_shows_the_secret(): void
    {
        $credentials = $this->make(ClientCredentials::class);

        $this->assertNoSecret($this->everyDump($credentials), 'credentials');
        $this->assertSame(['clientId' => 'test-client-id'], (array) $credentials);
        $this->assertSame('{"clientId":"test-client-id"}', json_encode($credentials));
        $this->assertSame(self::SECRET, $credentials->secret());
        $this->assertTrue($credentials->hasSecret());
        $this->assertFalse((new ClientCredentials('id', null))->hasSecret());
    }

    public function test_credentials_and_tokens_refuse_to_be_cloned(): void
    {
        // A copy would carry the public fields but not the secret.
        $this->assertFalse((new \ReflectionClass(ClientCredentials::class))->isCloneable());
        $this->assertFalse((new \ReflectionClass(AccessToken::class))->isCloneable());
    }

    public function test_no_dump_of_an_access_token_shows_the_token(): void
    {
        $token = AccessToken::fromArray($this->tokenResponse());

        $this->assertSame(self::TOKEN, $token->token());
        $this->assertNoSecret($this->everyDump($token), 'access token');
        $this->assertNoSecret((string) json_encode($token->toArray()), 'access token as array');
        $this->assertArrayNotHasKey('access_token', $token->toArray());
        $this->assertSame(3600, $token->expiresIn);

        $this->expectException(TbcConfigurationException::class);
        serialize($token);
    }

    public function test_no_dump_of_the_sdk_objects_shows_a_token_or_the_secret(): void
    {
        $this->fakeApi([
            self::BASE.'/bab/v1/accounts/*' => Http::response('{"currentBalance": 1, "availableBalance": 1}'),
            self::BASE.'/bab/v1/transfers/*' => Http::response(['transferId' => 7]),
        ]);
        Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');
        Tbc::transfers()->single()->findId('EXT-1');

        $manager = $this->make(TokenManager::class);
        $this->assertSame(self::TOKEN, $manager->for('accounts'));
        Http::assertSentCount(4);

        $objects = [
            'token manager' => $manager,
            'facade root' => Tbc::getFacadeRoot(),
            'http client' => $this->make(HttpClient::class),
            'balance endpoint' => Tbc::accounts()->balance(),
            'accounts' => Tbc::accounts(),
            'transfers' => Tbc::transfers(),
            'config' => Tbc::config(),
        ];

        foreach ($objects as $what => $object) {
            $this->assertNoSecret($this->everyDump($object), $what);
        }

        foreach (['token manager', 'facade root'] as $what) {
            try {
                serialize($objects[$what]);
                $this->fail("serialized the {$what}");
            } catch (TbcConfigurationException $e) {
                $this->assertStringContainsString('cannot be serialized', $e->getMessage());
            }
        }
    }

    private static function order(): SingleTransferOrder
    {
        return new SingleTransferOrder(
            debitAccount: new AccountIdentification('GE29TB7777777777777777', 'GEL'),
            transferType: TransferType::ToOwnAccount,
            amount: new Money('10.00', 'GEL'),
            description: 'Invoice',
            creditAccount: new AccountIdentification('GE29TB9999999999999999', 'GEL'),
            position: 1,
            transferExternalId: 'EXT-1',
        );
    }

    /**
     * @return array<string, array{string, \Closure(Request): mixed, \Closure(): mixed}>
     */
    public static function failures(): array
    {
        $balance = static fn (): mixed => Tbc::accounts()->balance()->get('GE48TB7873440574631292', 'GEL');
        $import = static fn (): mixed => Tbc::transfers()->single()->import(self::order());
        $basic = base64_encode('test-client-id:'.self::SECRET);

        return [
            'GET, exception carrying the request' => ['api', static fn (Request $r): mixed => throw new ConnectException('cURL error 7', $r->toPsrRequest()), $balance],
            'POST, exception carrying the request' => ['api', static fn (Request $r): mixed => throw new GuzzleRequestException('cURL error 56', $r->toPsrRequest()), $import],
            'token request, exception carrying the request' => ['token', static fn (Request $r): mixed => throw new ConnectException('cURL error 7', $r->toPsrRequest()), $balance],
            'GET, message naming the token' => ['api', static fn (Request $r): mixed => throw new \RuntimeException('refused '.$r->header('Authorization')[0]), $balance],
            'POST, message naming the token' => ['api', static fn (Request $r): mixed => throw new \RuntimeException('refused '.$r->header('Authorization')[0]), $import],
            'token request, message naming the credentials' => ['token', static fn (Request $r): mixed => throw new \RuntimeException('refused '.$r->header('Authorization')[0].' '.self::SECRET.' '.$basic), $balance],
            'GET, 500' => ['api', static fn (): mixed => Http::response('<html>error</html>', 500), $balance],
            'POST, 500' => ['api', static fn (): mixed => Http::response('<html>error</html>', 500), $import],
            'POST, 400 problem' => ['api', static fn (): mixed => Http::response(['title' => 'INVALID_ACCOUNT', 'traceId' => 't'], 400), $import],
            'token request, 401' => ['token', static fn (): mixed => Http::response(['error' => 'invalid_client', 'error_description' => 'bad'], 401), $balance],
        ];
    }

    /**
     * @param  \Closure(Request): mixed  $answer
     * @param  \Closure(): mixed  $call
     */
    #[DataProvider('failures')]
    public function test_no_dump_of_a_thrown_exception_or_its_causes_shows_a_token_or_the_secret(string $route, \Closure $answer, \Closure $call): void
    {
        $authorization = null;
        $seen = function (Request $request) use (&$authorization, $answer): mixed {
            $authorization = $request->header('Authorization')[0] ?? null;

            return $answer($request);
        };

        Http::preventStrayRequests();
        Http::fake($route === 'token'
            ? [self::TOKEN_URL => $seen]
            : [self::TOKEN_URL => Http::response($this->tokenResponse()), self::BASE.'/bab/v1/*' => $seen]);

        $thrown = null;
        $ignoreArgs = ini_get('zend.exception_ignore_args');

        try {
            // With arguments in the trace, the frames of the SDK itself must hold no secret.
            ini_set('zend.exception_ignore_args', '0');
            try {
                $call();
            } catch (TbcSdkException $e) {
                $thrown = $e;
            }
            $this->assertNotNull($thrown);
            $this->assertSame($route === 'token' ? 'Basic '.base64_encode('test-client-id:'.self::SECRET) : 'Bearer '.self::TOKEN, $authorization);

            $frames = 0;
            for ($x = $thrown; $x !== null; $x = $x->getPrevious()) {
                $this->assertInstanceOf(TbcSdkException::class, $x, 'an exception of the HTTP layer is kept in the chain');
                foreach ($x->getTrace() as $frame) {
                    if (str_starts_with($frame['class'] ?? '', 'GiorgiGrdzelidze\\TbcSdk\\') && ! str_contains($frame['class'] ?? '', '\\Tests\\')) {
                        $frames++;
                        $this->assertNoSecret($this->everyDump($frame['args'] ?? []).'.', 'arguments of '.($frame['class'] ?? '').'::'.$frame['function']);
                    }
                }
            }
            $this->assertGreaterThan(0, $frames);

            // The exception as a whole, as a logger or dd() prints it; the arguments of
            // the test runner's own frames hold the application, so they are left out here.
            ini_set('zend.exception_ignore_args', '1');
            $this->make(TokenManager::class)->forget('accounts');
            $this->make(TokenManager::class)->forget('transfers');
            try {
                $call();
                $this->fail('expected the same failure again');
            } catch (TbcSdkException $e) {
                $this->assertSame($thrown::class, $e::class);
                $this->assertNoSecret($this->everyDump($e).$e, $e::class);
            }
        } finally {
            ini_set('zend.exception_ignore_args', (string) $ignoreArgs);
        }
    }

    public function test_a_failing_cache_store_is_a_configuration_error_that_keeps_no_token(): void
    {
        $this->fakeApi([]);
        $store = new class(new ArrayStore) extends Repository
        {
            /**
             * @param  array<mixed>|string  $key
             */
            public function put($key, $value, $ttl = null): bool
            {
                throw new \RuntimeException('could not write '.(is_string($value) ? $value : ''));
            }
        };
        $manager = new TokenManager($store, Http::getFacadeRoot(), $this->make(TbcConfig::class), $this->make(ClientCredentials::class));

        try {
            $manager->for('accounts');
            $this->fail('expected a configuration exception');
        } catch (TbcConfigurationException $e) {
            $this->assertStringContainsString('could not write [redacted]', $e->getMessage());
            $this->assertNull($e->getPrevious());
            $this->assertNoSecret($e->getMessage(), 'message');
        }
    }

    public function test_a_cache_store_that_fails_to_read_or_forget_is_a_configuration_error(): void
    {
        $this->fakeApi([]);
        $store = new class(new ArrayStore) extends Repository
        {
            /**
             * @param  array<mixed>|string  $key
             */
            public function get($key, $default = null): mixed
            {
                throw new \RuntimeException('connection refused');
            }

            /**
             * @param  array<mixed>|string  $key
             */
            public function forget($key): bool
            {
                throw new \RuntimeException('connection refused');
            }
        };
        $manager = new TokenManager(static fn (): Repository => $store, Http::getFacadeRoot(), $this->make(TbcConfig::class), $this->make(ClientCredentials::class));

        foreach ([fn () => $manager->has('accounts'), fn () => $manager->for('accounts'), fn () => $manager->forget('accounts')] as $call) {
            try {
                $call();
                $this->fail('expected a configuration exception');
            } catch (TbcConfigurationException $e) {
                $this->assertStringContainsString('connection refused', $e->getMessage());
            }
        }

        Http::assertNothingSent();
    }
}
