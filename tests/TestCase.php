<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests;

use GiorgiGrdzelidze\TbcSdk\TbcSdkServiceProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    protected const BASE = 'https://test-api.tbcbank.ge';

    protected const TOKEN_URL = 'https://test-api.tbcbank.ge/oauth/token';

    protected function getPackageProviders($app): array
    {
        return [TbcSdkServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('tbc-sdk.environment', 'test');
        $app['config']->set('tbc-sdk.client_id', 'test-client-id');
        $app['config']->set('tbc-sdk.client_secret', 'test-client-secret');
        $app['config']->set('tbc-sdk.http.timeout', 10);
        $app['config']->set('tbc-sdk.http.retry_times', 1);
        $app['config']->set('tbc-sdk.http.retry_sleep_ms', 0);
    }

    protected function tearDown(): void
    {
        if (property_exists(Response::class, 'defaultJsonDecodingFlags')) {
            Response::$defaultJsonDecodingFlags = 0;
        }

        parent::tearDown();
    }

    /**
     * Make every Response::json() call in the app throw on bad JSON, where Laravel supports it.
     */
    protected function throwOnJsonErrorsAppWide(): void
    {
        if (! property_exists(Response::class, 'defaultJsonDecodingFlags')) {
            $this->markTestSkipped('This Laravel version has no app-wide JSON decoding flags.');
        }

        Response::$defaultJsonDecodingFlags = JSON_THROW_ON_ERROR;
    }

    protected function application(): Application
    {
        return $this->app ?? $this->fail('The application is not booted.');
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    protected function make(string $class): object
    {
        $instance = $this->application()->make($class);

        return $instance instanceof $class ? $instance : $this->fail("The container did not return a {$class}.");
    }

    /**
     * A documented example, decoded.
     *
     * @return array<mixed>
     */
    protected function fixture(string $name): array
    {
        $json = file_get_contents(__DIR__.'/Fixtures/'.$name.'.json');
        $this->assertIsString($json);
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($data);

        return $data;
    }

    /**
     * A documented example as its raw JSON text, served as TBC would send it.
     */
    protected function rawFixture(string $name): string
    {
        $json = file_get_contents(__DIR__.'/Fixtures/'.$name.'.json');
        $this->assertIsString($json);

        return $json;
    }

    /**
     * @param  array<mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function tokenResponse(array $overrides = []): array
    {
        return array_merge([
            'access_token' => 'token-1',
            'token_type' => 'Bearer',
            'scope' => 'bab_accounts',
            'issued_at' => 1718550000,
            'expires_in' => 3600,
        ], $overrides);
    }

    /**
     * Fake the token endpoint plus the given API routes.
     *
     * @param  array<string, mixed>  $routes
     */
    protected function fakeApi(array $routes): void
    {
        Http::preventStrayRequests();
        Http::fake(array_merge([self::TOKEN_URL => Http::response($this->tokenResponse())], $routes));
    }

    /**
     * Requests sent to the API, without the token requests.
     *
     * @return list<Request>
     */
    protected function apiRequests(): array
    {
        return array_values(array_map(
            static fn (array $pair): Request => $pair[0],
            array_filter(
                Http::recorded()->all(),
                static fn (array $pair): bool => ! str_starts_with($pair[0]->url(), self::TOKEN_URL),
            ),
        ));
    }

    /**
     * @return list<Request>
     */
    protected function tokenRequests(): array
    {
        return array_values(array_map(
            static fn (array $pair): Request => $pair[0],
            array_filter(
                Http::recorded()->all(),
                static fn (array $pair): bool => str_starts_with($pair[0]->url(), self::TOKEN_URL),
            ),
        ));
    }

    /**
     * Query parameters of a request, decoded.
     *
     * @return array<string, mixed>
     */
    protected function queryOf(Request $request): array
    {
        $query = (string) parse_url($request->url(), PHP_URL_QUERY);
        parse_str($query, $params);

        /** @var array<string, mixed> $params */
        return $params;
    }

    /**
     * @param  list<array<mixed>>  $transactions
     * @return array<string, mixed>
     */
    protected function movementsPage(array $transactions, int $total, int $pageIndex = 0, int $pageSize = 700): array
    {
        return [
            'transactions' => $transactions,
            'pager' => [['pageIndex' => $pageIndex, 'pageSize' => $pageSize]],
            'total' => $total,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function movements(int $count, int $offset = 0): array
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $n = $offset + $i;
            $rows[] = [
                'movementId' => sprintf('%012d.1', $n),
                'amount' => 1,
                'currency' => 'GEL',
                'isDebit' => true,
                'statusCode' => 0,
                'transactionType' => 30,
            ];
        }

        return $rows;
    }
}
