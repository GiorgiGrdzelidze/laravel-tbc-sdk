<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Exceptions\TbcConfigurationException;
use GiorgiGrdzelidze\TbcSdk\Support\ClientCredentials;
use GiorgiGrdzelidze\TbcSdk\Support\TbcConfig;
use GiorgiGrdzelidze\TbcSdk\TbcClient;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

final class ConfigTest extends TestCase
{
    public function test_production_is_the_default(): void
    {
        $config = TbcConfig::fromArray([]);

        $this->assertSame('production', $config->environment);
        $this->assertSame('https://api.tbcbank.ge', $config->baseUrl);
        $this->assertSame('https://api.tbcbank.ge/oauth/token', $config->tokenUrl);
        $this->assertSame('bab_accounts', $config->scope('accounts'));
        $this->assertSame('bab_transfers', $config->scope('transfers'));
        $this->assertNull($config->clientId);
    }

    public function test_package_config_file_resolves_to_production_hosts(): void
    {
        $file = require __DIR__.'/../../config/tbc-sdk.php';
        $config = TbcConfig::fromArray($file);

        $this->assertSame('https://api.tbcbank.ge', $config->baseUrl);
        $this->assertSame(30, $config->timeout);
        $this->assertSame(10, $config->connectTimeout);
        $this->assertSame(2, $config->retryTimes);
        $this->assertSame(250, $config->retrySleepMs);
        $this->assertSame(60, $config->safetyTtl);
        $this->assertNull($config->cacheStore);
        $this->assertSame('tbc-sdk:token:', $config->cacheKeyPrefix);
    }

    #[DataProvider('environmentNames')]
    public function test_test_environment_uses_the_test_host(string $environment): void
    {
        $config = TbcConfig::fromArray(['environment' => $environment]);

        $this->assertSame('test', $config->environment);
        $this->assertSame('https://test-api.tbcbank.ge', $config->baseUrl);
        $this->assertSame('https://test-api.tbcbank.ge/oauth/token', $config->tokenUrl);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function environmentNames(): array
    {
        return ['test' => ['test'], 'sandbox' => ['sandbox'], 'upper case' => [' TEST ']];
    }

    public function test_explicit_urls_override_the_environment_and_lose_trailing_slash(): void
    {
        $config = TbcConfig::fromArray([
            'environment' => 'test',
            'base_url' => 'https://proxy.example.com/tbc/',
            'token_url' => 'https://auth.example.com/token/',
        ]);

        $this->assertSame('https://proxy.example.com/tbc', $config->baseUrl);
        $this->assertSame('https://auth.example.com/token', $config->tokenUrl);
    }

    public function test_token_url_follows_an_overridden_base_url(): void
    {
        $config = TbcConfig::fromArray(['base_url' => 'https://proxy.example.com']);

        $this->assertSame('https://proxy.example.com/oauth/token', $config->tokenUrl);
    }

    public function test_empty_strings_count_as_not_set(): void
    {
        $config = TbcConfig::fromArray(['base_url' => '', 'token_url' => '  ', 'client_id' => '', 'client_secret' => ' ']);

        $this->assertSame('https://api.tbcbank.ge', $config->baseUrl);
        $this->assertNull($config->clientId);
        $this->assertFalse(ClientCredentials::fromArray(['client_id' => '', 'client_secret' => ' '])->hasSecret());
    }

    public function test_unknown_environment_is_refused(): void
    {
        $this->expectException(TbcConfigurationException::class);
        $this->expectExceptionMessage("Unknown TBC environment 'staging'");

        TbcConfig::fromArray(['environment' => 'staging']);
    }

    #[DataProvider('badUrls')]
    public function test_non_https_or_invalid_urls_are_refused(string $key, string $url): void
    {
        $this->expectException(TbcConfigurationException::class);
        $this->expectExceptionMessage("tbc-sdk.{$key} must be an https URL");

        TbcConfig::fromArray([$key => $url]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function badUrls(): array
    {
        return [
            'http base' => ['base_url', 'http://api.tbcbank.ge'],
            'garbage base' => ['base_url', 'not a url'],
            'http token' => ['token_url', 'http://api.tbcbank.ge/oauth/token'],
        ];
    }

    public function test_empty_scope_is_refused(): void
    {
        $this->expectException(TbcConfigurationException::class);
        $this->expectExceptionMessage("The scope for 'accounts' is empty.");

        TbcConfig::fromArray(['scopes' => ['accounts' => ' ']]);
    }

    public function test_unknown_scope_domain_is_refused(): void
    {
        $this->expectException(TbcConfigurationException::class);

        TbcConfig::fromArray([])->scope('cards');
    }

    public function test_negative_http_setting_is_refused(): void
    {
        $this->expectException(TbcConfigurationException::class);
        $this->expectExceptionMessage('tbc-sdk.http.retry_times must be a whole number of at least 1.');

        TbcConfig::fromArray(['http' => ['retry_times' => -1]]);
    }

    public function test_invalid_config_surfaces_when_the_client_is_resolved(): void
    {
        config(['tbc-sdk.environment' => 'nowhere']);

        $this->expectException(TbcConfigurationException::class);

        $this->application()->make('tbc');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function badNumbers(): array
    {
        return [
            'zero timeout' => [['http' => ['timeout' => 0]], 'http.timeout must be a whole number of at least 1'],
            'text timeout' => [['http' => ['timeout' => 'abc']], 'http.timeout must be a whole number of at least 1'],
            'fractional timeout' => [['http' => ['timeout' => '1.5']], 'http.timeout must be a whole number of at least 1'],
            'zero connect timeout' => [['http' => ['connect_timeout' => '0']], 'http.connect_timeout must be a whole number of at least 1'],
            'zero retry times' => [['http' => ['retry_times' => 0]], 'http.retry_times must be a whole number of at least 1'],
            'negative retry sleep' => [['http' => ['retry_sleep_ms' => -1]], 'http.retry_sleep_ms must be a whole number of at least 0'],
            'negative safety ttl' => [['token_cache' => ['safety_ttl' => '-5']], 'token_cache.safety_ttl must be a whole number of at least 0'],
            'text safety ttl' => [['token_cache' => ['safety_ttl' => 'soon']], 'token_cache.safety_ttl must be a whole number of at least 0'],
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    #[DataProvider('badNumbers')]
    public function test_numbers_out_of_range_are_refused(array $config, string $message): void
    {
        $this->expectException(TbcConfigurationException::class);
        $this->expectExceptionMessage($message);

        TbcConfig::fromArray($config);
    }

    public function test_numbers_from_env_strings_are_read(): void
    {
        $config = TbcConfig::fromArray(['http' => ['timeout' => '45', 'connect_timeout' => '5', 'retry_times' => '1', 'retry_sleep_ms' => '0'], 'token_cache' => ['safety_ttl' => '0', 'store' => ' redis ']]);

        $this->assertSame(45, $config->timeout);
        $this->assertSame(5, $config->connectTimeout);
        $this->assertSame(1, $config->retryTimes);
        $this->assertSame(0, $config->retrySleepMs);
        $this->assertSame(0, $config->safetyTtl);
        $this->assertSame('redis', $config->cacheStore);
    }

    public function test_an_unknown_cache_store_fails_on_first_use_as_a_configuration_error(): void
    {
        config(['tbc-sdk.token_cache.store' => 'nowhere']);
        $this->fakeApi([]);

        $client = $this->application()->make('tbc');
        $this->assertInstanceOf(TbcClient::class, $client);

        try {
            $client->accounts()->balance()->get('GE48TB7873440574631292', 'GEL');
            $this->fail('expected a configuration exception');
        } catch (TbcConfigurationException $e) {
            $this->assertStringContainsString("token cache store 'nowhere' cannot be used", $e->getMessage());
            $this->assertStringContainsString('TBC_TOKEN_CACHE_STORE', $e->getMessage());
        }

        Http::assertNothingSent();
    }
}
