<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Tests\Unit;

use GiorgiGrdzelidze\TbcSdk\Accounts\AccountsClient;
use GiorgiGrdzelidze\TbcSdk\Auth\TokenManager;
use GiorgiGrdzelidze\TbcSdk\Contracts\HttpClientContract;
use GiorgiGrdzelidze\TbcSdk\Facades\Tbc;
use GiorgiGrdzelidze\TbcSdk\Http\HttpClient;
use GiorgiGrdzelidze\TbcSdk\TbcClient;
use GiorgiGrdzelidze\TbcSdk\TbcSdkServiceProvider;
use GiorgiGrdzelidze\TbcSdk\Tests\TestCase;
use GiorgiGrdzelidze\TbcSdk\Transfers\TransfersClient;
use Illuminate\Support\ServiceProvider;

final class ServiceProviderTest extends TestCase
{
    public function test_client_is_a_singleton_with_alias(): void
    {
        $client = $this->make(TbcClient::class);

        $this->assertSame($client, $this->make(TbcClient::class));
        $this->assertSame($client, $this->application()->make('tbc'));
    }

    public function test_http_client_and_token_manager_are_singletons(): void
    {
        $this->assertSame($this->make(TokenManager::class), $this->make(TokenManager::class));
        $this->assertSame($this->make(HttpClient::class), $this->make(HttpClientContract::class));
    }

    public function test_facade_reaches_both_parts(): void
    {
        $this->assertInstanceOf(AccountsClient::class, Tbc::accounts());
        $this->assertInstanceOf(TransfersClient::class, Tbc::transfers());
        $this->assertSame(Tbc::accounts(), Tbc::accounts());
        $this->assertSame('test', Tbc::config()->environment);
    }

    public function test_provider_is_not_deferred_so_its_boot_always_runs(): void
    {
        $provider = new TbcSdkServiceProvider($this->application());

        $this->assertFalse($provider->isDeferred());
        $this->assertSame([], $provider->provides());
    }

    public function test_config_is_merged(): void
    {
        $this->assertSame('bab_accounts', config('tbc-sdk.scopes.accounts'));
        $this->assertSame('tbc-sdk:token:', config('tbc-sdk.token_cache.key_prefix'));
    }

    public function test_config_is_publishable(): void
    {
        $paths = ServiceProvider::pathsToPublish(TbcSdkServiceProvider::class, 'tbc-sdk-config');

        $this->assertCount(1, $paths);
        $this->assertStringEndsWith('config/tbc-sdk.php', (string) array_key_first($paths));
    }

    public function test_named_token_cache_store_is_used(): void
    {
        config(['cache.stores.tbc' => ['driver' => 'array'], 'tbc-sdk.token_cache.store' => 'tbc']);
        $this->fakeApi([]);

        $this->make(TokenManager::class)->for('accounts');

        $this->assertCount(1, array_filter(
            array_keys((fn (): array => $this->storage)->call($this->application()->make('cache')->store('tbc')->getStore())),
            static fn (string $key): bool => str_starts_with($key, 'tbc-sdk:token:accounts:'),
        ));
    }
}
